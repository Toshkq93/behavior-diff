<?php

namespace Toshkq93\BehaviorDiff\Runner;

use Toshkq93\BehaviorDiff\Cases\RequestCase;
use Toshkq93\BehaviorDiff\Result\CaseResult;
use Toshkq93\BehaviorDiff\Result\ResultFile;

/**
 * Runs a native PHP application with PHP's built-in web server (php -S)
 * and sends the cases to it over HTTP, one at a time.
 *
 * Every request goes through a prepend file that records PHP errors,
 * mail() is redirected to a file, and the random seed is fixed.
 * The application keeps its own database: the cases run in a fixed order
 * from the state left by the `reset` command, so two runs that behave the
 * same leave the same data behind at every step.
 */
final class BuiltinServerRunner implements Runner
{
    /** @var array{docroot: string, router: string|null, php: string, ini: array<string, string>, env: array<string, string>, prepend: string|null, reset: string|null, reset_each: bool, seed: int, timeout: float, host: string, port: int|null} */
    private $options;

    /** @var resource|null */
    private $process;

    /** @var string */
    private $workDir;

    /** @var string */
    private $baseUrl = '';

    /**
     * @param array<string, mixed> $options see the `server` section of the config
     */
    public function __construct(array $options)
    {
        $options += [
            'router' => null,
            'php' => PHP_BINARY,
            'ini' => [],
            'env' => [],
            'prepend' => null,
            'reset' => null,
            'reset_each' => false,
            'seed' => 1,
            'timeout' => 30.0,
            'host' => '127.0.0.1',
            'port' => null,
        ];

        // Keys set to null in the config mean "the default".
        foreach (['php' => PHP_BINARY, 'seed' => 1, 'timeout' => 30.0, 'host' => '127.0.0.1', 'ini' => [], 'env' => []] as $key => $default) {
            if ($options[$key] === null) {
                $options[$key] = $default;
            }
        }

        if (! isset($options['docroot']) || ! is_dir($options['docroot'])) {
            throw new \InvalidArgumentException('server.docroot must be an existing directory.');
        }

        $this->options = $options;
    }

    public function run(array $cases, ResultFile $results, ?callable $progress = null): void
    {
        $this->workDir = sys_get_temp_dir().'/behavior-diff-'.getmypid().'-'.mt_rand();
        mkdir($this->workDir, 0777, true);

        try {
            $this->reset();
            $this->start();
            $jars = [];

            foreach ($cases as $case) {
                if ($this->options['reset_each']) {
                    $this->reset();
                }

                if ($case->scenario === null) {
                    $jar = new CookieJar();
                } else {
                    $jar = isset($jars[$case->scenario]) ? $jars[$case->scenario] : ($jars[$case->scenario] = new CookieJar());
                }

                $result = $this->runCase($case, $jar);
                $results->add($result);

                if ($progress !== null) {
                    $progress($case, $result);
                }
            }
        } finally {
            $this->stop();
            $this->removeWorkDir();
        }
    }

    private function runCase(RequestCase $case, CookieJar $jar): CaseResult
    {
        $this->clearCaptures();

        $headers = ['x-behavior-diff-case' => $case->id];

        if ($case->user !== null) {
            $headers['x-behavior-diff-user'] = (string) $case->user;
        }

        if (($cookie = $jar->header()) !== null) {
            $headers['cookie'] = $cookie;
        }

        $client = new HttpClient($this->baseUrl, (float) $this->options['timeout']);
        $started = microtime(true);
        $response = $client->send($case, $headers);
        $duration = (microtime(true) - $started) * 1000;

        $errors = $this->capturedErrors();

        if ($response['status'] === 0) {
            $errors[] = ['type' => 'no_response', 'message' => (string) $response['error']];
            // A hung or crashed server would fail every following case.
            $this->stop();
            $this->start();
        }

        $jar->store($response['cookies']);

        return new CaseResult(
            $case->id,
            $response['status'],
            $response['headers'],
            $response['body'],
            $errors,
            ['mail' => $this->capturedMail()],
            $duration
        );
    }

    private function start(): void
    {
        $port = $this->options['port'] !== null ? (int) $this->options['port'] : self::freePort($this->options['host']);
        $this->baseUrl = 'http://'.$this->options['host'].':'.$port;
        $php = $this->options['php'];

        $ini = $this->options['ini'] + [
            'auto_prepend_file' => dirname(__DIR__, 2).'/resources/prepend.php',
            'display_errors' => '0',
            'log_errors' => '0',
            'html_errors' => '0',
            'error_reporting' => '-1',
            'sendmail_path' => $php.' '.dirname(__DIR__, 2).'/resources/sendmail.php',
        ];

        $command = escapeshellarg($php);

        foreach ($ini as $name => $value) {
            $command .= ' -d '.escapeshellarg($name.'='.$value);
        }

        $command .= ' -S '.escapeshellarg($this->options['host'].':'.$port).' -t '.escapeshellarg($this->options['docroot']);

        if ($this->options['router'] !== null) {
            $command .= ' '.escapeshellarg($this->options['router']);
        }

        $env = array_merge(self::environment(), $this->options['env'], [
            'BEHAVIOR_DIFF_DIR' => $this->workDir,
            'BEHAVIOR_DIFF_SEED' => (string) $this->options['seed'],
            'BEHAVIOR_DIFF_PREPEND' => $this->options['prepend'] !== null ? (string) realpath($this->options['prepend']) : '',
        ]);

        $log = $this->workDir.'/server.log';
        // exec replaces the shell, so proc_terminate() stops the server itself.
        $process = proc_open(
            (DIRECTORY_SEPARATOR === '\\' ? '' : 'exec ').$command,
            [0 => ['pipe', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']],
            $pipes,
            $this->options['docroot'],
            $env
        );

        if (! is_resource($process)) {
            throw new \RuntimeException('Cannot start the PHP built-in server: '.$command);
        }

        $this->process = $process;

        $deadline = microtime(true) + 10;

        while (microtime(true) < $deadline) {
            $socket = @fsockopen($this->options['host'], $port, $errno, $errstr, 0.2);

            if ($socket !== false) {
                fclose($socket);

                return;
            }

            $status = proc_get_status($process);

            if (! $status['running']) {
                break;
            }

            usleep(50000);
        }

        $output = is_file($log) ? trim((string) file_get_contents($log)) : '';
        $this->stop();

        throw new \RuntimeException("The PHP built-in server did not start.\nCommand: {$command}\n{$output}");
    }

    private function stop(): void
    {
        if (is_resource($this->process)) {
            proc_terminate($this->process);
            proc_close($this->process);
        }

        $this->process = null;
    }

    private function reset(): void
    {
        if ($this->options['reset'] === null || $this->options['reset'] === '') {
            return;
        }

        exec($this->options['reset'].' 2>&1', $output, $code);

        if ($code !== 0) {
            throw new \RuntimeException("Reset command failed ({$code}): {$this->options['reset']}\n".implode("\n", $output));
        }
    }

    private function clearCaptures(): void
    {
        // No GLOB_BRACE: it does not exist on musl (Alpine images).
        $files = array_merge(glob($this->workDir.'/errors.jsonl') ?: [], glob($this->workDir.'/mail-*.eml') ?: []);

        foreach ($files as $file) {
            unlink($file);
        }
    }

    /** @return list<array<string, mixed>> */
    private function capturedErrors(): array
    {
        $file = $this->workDir.'/errors.jsonl';

        if (! is_file($file)) {
            return [];
        }

        $errors = [];

        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $error = json_decode($line, true);

            if (is_array($error)) {
                $errors[] = $error;
            }
        }

        return $errors;
    }

    /** @return list<string> messages without volatile headers */
    private function capturedMail(): array
    {
        $files = glob($this->workDir.'/mail-*.eml') ?: [];
        sort($files);
        $mail = [];

        foreach ($files as $file) {
            $message = str_replace("\r\n", "\n", (string) file_get_contents($file));
            $mail[] = (string) preg_replace('/^(Date|Message-ID|X-Mailer|X-PHP-Originating-Script):.*\n/mi', '', $message);
        }

        return $mail;
    }

    private function removeWorkDir(): void
    {
        foreach (glob($this->workDir.'/*') ?: [] as $file) {
            unlink($file);
        }

        @rmdir($this->workDir);
    }

    private static function freePort(string $host): int
    {
        $socket = stream_socket_server('tcp://'.$host.':0', $errno, $errstr);

        if ($socket === false) {
            throw new \RuntimeException("Cannot find a free port: {$errstr}");
        }

        $name = (string) stream_socket_get_name($socket, false);
        fclose($socket);

        return (int) substr($name, strrpos($name, ':') + 1);
    }

    /** @return array<string, string> */
    private static function environment(): array
    {
        $env = getenv();

        return is_array($env) ? $env : [];
    }
}
