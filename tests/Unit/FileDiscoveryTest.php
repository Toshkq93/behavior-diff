<?php

namespace Toshkq93\BehaviorDiff\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Toshkq93\BehaviorDiff\Discovery\FileDiscovery;
use Toshkq93\BehaviorDiff\Discovery\Param;

class FileDiscoveryTest extends TestCase
{
    public function test_reads_superglobal_keys_and_casts(): void
    {
        $usage = FileDiscovery::readParams(<<<'PHP'
<?php
$id = (int) $_GET['id'];
$page = intval($_GET["page"]);
$q = $_REQUEST['q'] ?? '';
$name = $_POST['name'];
$limit = filter_input(INPUT_GET, 'limit', FILTER_VALIDATE_INT);
$sort = filter_input(INPUT_GET, 'sort');
echo $q;
PHP
        );

        $this->assertSame(['id' => Param::TYPE_INT, 'page' => Param::TYPE_INT, 'limit' => Param::TYPE_INT, 'sort' => null], $usage['get']);
        $this->assertSame(['name' => null], $usage['post']);
        $this->assertSame(['q' => null], $usage['request']);
        $this->assertFalse($usage['definitionsOnly']);
    }

    public function test_class_files_without_request_handling_are_definitions(): void
    {
        $usage = FileDiscovery::readParams('<?php class Helper { public function x() { return 1; } }');

        $this->assertTrue($usage['definitionsOnly']);
    }

    public function test_discovers_get_and_post_endpoints(): void
    {
        $endpoints = (new FileDiscovery(__DIR__.'/../Fixtures/native-app/public'))->discover();
        $names = array_map(function ($endpoint) {
            return $endpoint->name();
        }, $endpoints);

        $this->assertSame([
            'GET /admin/contact.php',
            'POST /admin/contact.php',
            'GET /index.php',
            'GET /price.php',
            'GET /report.php',
            'GET /search.php',
            'GET /user.php',
        ], $names);

        $post = $endpoints[1];
        $this->assertSame(['body:email', 'body:message'], array_keys($post->params));
        $this->assertSame(Param::TYPE_EMAIL, $post->params['body:email']->type);
    }

    public function test_excludes_directories_and_patterns(): void
    {
        $endpoints = (new FileDiscovery(__DIR__.'/../Fixtures/native-app/public', ['admin']))->discover();

        foreach ($endpoints as $endpoint) {
            $this->assertStringNotContainsString('/admin/', $endpoint->uri);
        }
    }
}
