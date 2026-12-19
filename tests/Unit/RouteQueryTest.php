<?php

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The rewrite rule writes the request path into q. Where the path is written
 * decoded, an encoded & in it starts a second q and PHP routes on the last
 * one, so index.php refuses a query string holding two.
 *
 * core.php is loaded in its own php process, as the unit bootstrap declares
 * some of its functions.
 */
final class RouteQueryTest extends TestCase
{
    private function ambiguous(array $queries): array
    {
        $root = dirname(__DIR__, 2);
        $code = sprintf(
            'define("EMONCMS_EXEC", 1); chdir(%s); require "core.php"; '
            . '$out = []; foreach (json_decode(%s, true) as $q) $out[] = route_query_is_ambiguous($q); '
            . 'echo json_encode($out);',
            var_export($root, true),
            var_export(json_encode($queries), true)
        );
        $output = $this->runPhp($code);
        return json_decode((string) $output, true);
    }

    /**
     * Runs $code in a fresh PHP process and returns its stdout and stderr.
     *
     * The command is passed as an argument array so the quoting of the code
     * itself survives on every platform: a hand-built shell_exec string breaks
     * the double quotes inside -r code on Windows.
     */
    private function runPhp(string $code): string
    {
        $proc = proc_open([PHP_BINARY, '-r', $code], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $stdout = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        proc_close($proc);
        return $stdout . $stderr;
    }

    #[Test]
    public function one_q_is_accepted(): void
    {
        $this->assertSame(
            [false, false, false, false, false],
            $this->ambiguous([
                '',
                'q=feed/list.json',
                'q=feed/data.json&id=1&start=0',
                'q=dashboard/view&id=3&apikey=abc',
                'q=x&qq=1&aq=2&Q=3',
            ])
        );
    }

    #[Test]
    public function a_second_q_is_refused(): void
    {
        $this->assertSame(
            [true, true, true, true, true],
            $this->ambiguous([
                'q=EnergyPi&q=feed/delete.json&id=5',
                'q=version&%71=feed/delete.json',
                'q=a& q=b',
                'q=a&q[]=b',
                'q[]=a&q[]=b',
            ])
        );
    }
}
