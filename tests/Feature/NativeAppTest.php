<?php

namespace Toshkq93\BehaviorDiff\Tests\Feature;

use PHPUnit\Framework\TestCase;
use Toshkq93\BehaviorDiff\Cli\Application;
use Toshkq93\BehaviorDiff\Result\ResultFile;

/**
 * Drives the CLI on the fixture application with the PHP running the tests:
 * scan, two runs, diff. Both runs use the same PHP, so they must be identical.
 */
class NativeAppTest extends TestCase
{
    /** @var string */
    private $app;

    /** @var string */
    private $work;

    /** @var string */
    private $cwd;

    protected function setUp(): void
    {
        $this->app = realpath(__DIR__.'/../Fixtures/native-app');
        $this->work = sys_get_temp_dir().'/bd-feature-'.mt_rand();
        mkdir($this->work);
        $this->cwd = getcwd();
        chdir($this->app);
    }

    protected function tearDown(): void
    {
        chdir($this->cwd);

        foreach (glob($this->work.'/*') ?: [] as $file) {
            unlink($file);
        }

        rmdir($this->work);
    }

    private function cli(array $argv): array
    {
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new Application($out, $err))->run($argv);
        rewind($out);
        rewind($err);

        return [$code, stream_get_contents($out), stream_get_contents($err)];
    }

    public function test_scan_run_and_diff(): void
    {
        $cases = $this->work.'/cases.json';

        list($code, $out) = $this->cli(['scan', '--out='.$cases]);
        $this->assertSame(0, $code);
        $this->assertStringContainsString('7 endpoints', $out);

        list($code) = $this->cli(['run', '--cases='.$cases, '--out='.$this->work.'/a.jsonl', '--quiet']);
        $this->assertSame(0, $code);
        list($code) = $this->cli(['run', '--cases='.$cases, '--out='.$this->work.'/b.jsonl', '--quiet']);
        $this->assertSame(0, $code);

        $results = ResultFile::read($this->work.'/a.jsonl')['results'];
        $byTitle = [];

        foreach (json_decode((string) file_get_contents($cases), true)['cases'] as $case) {
            $byTitle[$case['endpoint'].' '.$case['label']] = $results[$case['id']];
        }

        // mail() is captured instead of sent.
        $contact = $byTitle['POST /admin/contact.php base'];
        $this->assertSame(200, $contact->status);
        $this->assertStringContainsString('Subject: Contact from test@example.com', $contact->effects['mail'][0]);

        // Errors of the request are recorded.
        $search = $byTitle['GET /search.php q=[array]'];
        $types = array_column($search->errors, 'type');
        $this->assertTrue(in_array('fatal', $types, true) || in_array('warning', $types, true));

        list($code, $out) = $this->cli(['diff', $this->work.'/a.jsonl', $this->work.'/b.jsonl', '--cases='.$cases, '--html='.$this->work.'/report.html', '--no-colors']);
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('No differences found.', $out);
        $this->assertStringContainsString('<title>Behavior diff', (string) file_get_contents($this->work.'/report.html'));
    }
}
