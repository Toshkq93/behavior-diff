<?php

namespace Toshkq93\BehaviorDiff\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Toshkq93\BehaviorDiff\Cases\CaseBuilder;
use Toshkq93\BehaviorDiff\Cases\CaseFile;
use Toshkq93\BehaviorDiff\Discovery\Endpoint;
use Toshkq93\BehaviorDiff\Discovery\Param;

class CaseBuilderTest extends TestCase
{
    public function test_base_case_then_one_variant_per_parameter_value(): void
    {
        $endpoint = new Endpoint('GET', '/user.php', [new Param('id', Param::IN_QUERY, Param::TYPE_INT)]);
        $cases = (new CaseBuilder(['id' => [5, 6]]))->buildEndpoint($endpoint);

        $this->assertSame('base', $cases[0]->label);
        $this->assertSame(['id' => 5], $cases[0]->query);

        $labels = array_map(function ($case) {
            return $case->label;
        }, $cases);

        $this->assertContains('id=6', $labels);
        $this->assertContains('id=abc', $labels);
        $this->assertContains('id=missing', $labels);
        $this->assertContains('id=[array]', $labels);

        $missing = $cases[array_search('id=missing', $labels, true)];
        $this->assertSame([], $missing->query);
    }

    public function test_path_parameters_are_substituted(): void
    {
        $endpoint = new Endpoint('GET', '/posts/{post}/comments/{page?}', [new Param('post', Param::IN_PATH, Param::TYPE_INT, true, [3])]);
        $cases = (new CaseBuilder())->buildEndpoint($endpoint);

        $this->assertSame('/posts/3/comments', $cases[0]->uri);
        $this->assertSame('/posts/999999999/comments', $cases[1]->uri);
    }

    public function test_one_set_of_cases_per_user_and_stable_ids(): void
    {
        $endpoint = new Endpoint('GET', '/a', [new Param('q')], [null, 1]);
        $first = (new CaseBuilder())->buildEndpoint($endpoint);
        $second = (new CaseBuilder())->buildEndpoint($endpoint);

        $this->assertSame(array_map(function ($c) {
            return $c->id;
        }, $first), array_map(function ($c) {
            return $c->id;
        }, $second));

        $users = array_unique(array_map(function ($c) {
            return json_encode($c->user);
        }, $first));
        $this->assertSame(['null', '1'], array_values($users));
    }

    public function test_cases_file_round_trip(): void
    {
        $cases = (new CaseBuilder())->build([
            new Endpoint('POST', '/form.php', [new Param('email', Param::IN_BODY, Param::TYPE_EMAIL)]),
        ]);
        $path = sys_get_temp_dir().'/bd-cases-'.mt_rand().'.json';

        CaseFile::write($path, $cases);
        $read = CaseFile::read($path);
        unlink($path);

        $this->assertEquals($cases, $read);
    }
}
