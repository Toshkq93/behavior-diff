<?php

namespace Toshkq93\BehaviorDiff\Discovery;

/**
 * Endpoints of a classic PHP application where every page is a file
 * under the document root: /users.php?id=1, /admin/edit.php.
 *
 * Request parameters are found by reading the code of each file:
 * $_GET['id'], $_POST['name'], $_REQUEST['q'], filter_input(INPUT_GET, 'page').
 * A file that reads $_POST gets a POST endpoint as well as a GET one.
 */
final class FileDiscovery implements Discovery
{
    const DEFAULT_EXCLUDE = ['vendor', 'node_modules', '.git', 'tests', 'test', 'storage', 'cache', 'tmp'];

    /** @var string */
    private $root;

    /** @var list<string> */
    private $exclude;

    /**
     * @param list<string> $exclude Directory names or fnmatch() patterns of relative paths to skip
     */
    public function __construct(string $root, array $exclude = self::DEFAULT_EXCLUDE)
    {
        $real = realpath($root);

        if ($real === false || ! is_dir($real)) {
            throw new \InvalidArgumentException("Document root [{$root}] does not exist.");
        }

        $this->root = $real;
        $this->exclude = $exclude;
    }

    public function discover(): array
    {
        $endpoints = [];

        foreach ($this->files() as $relative) {
            $code = (string) file_get_contents($this->root.'/'.$relative);
            $usage = self::readParams($code);

            if ($usage['definitionsOnly']) {
                continue;
            }

            $uri = '/'.$relative;
            $query = array_merge($usage['get'], $usage['request']);

            $endpoints[] = new Endpoint('GET', $uri, $this->params($query, Param::IN_QUERY), [null], $relative);

            if ($usage['post'] !== []) {
                $params = array_merge(
                    $this->params($usage['get'], Param::IN_QUERY),
                    $this->params(array_merge($usage['post'], $usage['request']), Param::IN_BODY)
                );

                $endpoints[] = new Endpoint('POST', $uri, $params, [null], $relative);
            }
        }

        return $endpoints;
    }

    /**
     * @param array<string, string|null> $names name => type hint from the code
     * @return list<Param>
     */
    private function params(array $names, string $in): array
    {
        $params = [];

        foreach ($names as $name => $hint) {
            $params[] = new Param($name, $in, $hint !== null ? $hint : Param::guessType($name));
        }

        return $params;
    }

    /** @return list<string> paths relative to the root, sorted */
    private function files(): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveCallbackFilterIterator(
                new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS),
                function (\SplFileInfo $file) {
                    return ! $this->excluded($this->relative($file->getPathname()), $file->isDir());
                }
            )
        );

        foreach ($iterator as $file) {
            /** @var \SplFileInfo $file */
            if ($file->isFile() && strtolower($file->getExtension()) === 'php') {
                $files[] = $this->relative($file->getPathname());
            }
        }

        sort($files);

        return $files;
    }

    private function relative(string $path): string
    {
        return ltrim(str_replace('\\', '/', substr($path, strlen($this->root))), '/');
    }

    private function excluded(string $relative, bool $isDir): bool
    {
        foreach ($this->exclude as $pattern) {
            if ($isDir && basename($relative) === $pattern) {
                return true;
            }

            if (fnmatch($pattern, $relative)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Superglobal keys the code reads, with a type hint when the value is cast.
     *
     * @return array{get: array<string, string|null>, post: array<string, string|null>, request: array<string, string|null>, definitionsOnly: bool}
     */
    public static function readParams(string $code): array
    {
        $result = ['get' => [], 'post' => [], 'request' => [], 'definitionsOnly' => false];
        $tokens = array_values(array_filter(token_get_all($code), function ($token) {
            return ! is_array($token) || ! in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true);
        }));

        $sources = ['$_GET' => 'get', '$_POST' => 'post', '$_REQUEST' => 'request'];
        $inputs = ['INPUT_GET' => 'get', 'INPUT_POST' => 'post', 'INPUT_REQUEST' => 'request'];
        $declares = false;
        $runs = false;
        $count = count($tokens);

        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];

            if (! is_array($token)) {
                continue;
            }

            if (in_array($token[0], [T_CLASS, T_INTERFACE, T_TRAIT], true)) {
                $declares = true;
            }

            if (in_array($token[0], [T_ECHO, T_PRINT, T_INLINE_HTML, T_EXIT], true)) {
                $runs = true;
            }

            // $_GET['id']
            if ($token[0] === T_VARIABLE && isset($sources[$token[1]])
                && self::text($tokens, $i + 1) === '[' && self::isString($tokens, $i + 2)) {
                $name = self::unquote($tokens[$i + 2][1]);
                $result[$sources[$token[1]]][$name] = self::merge(
                    isset($result[$sources[$token[1]]][$name]) ? $result[$sources[$token[1]]][$name] : null,
                    self::castBefore($tokens, $i)
                );
                $runs = true;
            }

            // filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT)
            if ($token[0] === T_STRING && strtolower($token[1]) === 'filter_input'
                && self::text($tokens, $i + 1) === '(' && isset($inputs[self::text($tokens, $i + 2)])
                && self::text($tokens, $i + 3) === ',' && self::isString($tokens, $i + 4)) {
                $name = self::unquote($tokens[$i + 4][1]);
                $hint = self::text($tokens, $i + 5) === ',' && self::text($tokens, $i + 6) === 'FILTER_VALIDATE_INT' ? Param::TYPE_INT : null;
                $source = $inputs[self::text($tokens, $i + 2)];
                $result[$source][$name] = self::merge(isset($result[$source][$name]) ? $result[$source][$name] : null, $hint);
                $runs = true;
            }
        }

        $result['definitionsOnly'] = $declares && ! $runs;

        return $result;
    }

    /** Type implied by a cast right before the superglobal: (int) $_GET['id'], intval($_GET['id']). */
    private static function castBefore(array $tokens, int $i): ?string
    {
        $previous = $i > 0 ? $tokens[$i - 1] : null;

        if (is_array($previous)) {
            if ($previous[0] === T_INT_CAST) {
                return Param::TYPE_INT;
            }

            if ($previous[0] === T_DOUBLE_CAST) {
                return Param::TYPE_FLOAT;
            }

            if ($previous[0] === T_BOOL_CAST) {
                return Param::TYPE_BOOL;
            }
        }

        if ($previous === '(' && $i > 1 && is_array($tokens[$i - 2]) && $tokens[$i - 2][0] === T_STRING) {
            $function = strtolower($tokens[$i - 2][1]);

            if (in_array($function, ['intval', 'absint'], true)) {
                return Param::TYPE_INT;
            }

            if (in_array($function, ['floatval', 'doubleval'], true)) {
                return Param::TYPE_FLOAT;
            }
        }

        return null;
    }

    private static function merge(?string $known, ?string $hint): ?string
    {
        return $known !== null ? $known : $hint;
    }

    private static function text(array $tokens, int $i): string
    {
        if (! isset($tokens[$i])) {
            return '';
        }

        return is_array($tokens[$i]) ? $tokens[$i][1] : $tokens[$i];
    }

    private static function isString(array $tokens, int $i): bool
    {
        return isset($tokens[$i]) && is_array($tokens[$i]) && $tokens[$i][0] === T_CONSTANT_ENCAPSED_STRING;
    }

    private static function unquote(string $literal): string
    {
        return stripcslashes(substr($literal, 1, -1));
    }
}
