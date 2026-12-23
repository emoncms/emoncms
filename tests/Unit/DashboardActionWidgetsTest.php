<?php

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The button and curl widgets act in the session of whoever views the page, so
 * a public dashboard can be used to aim them at another account. They load only
 * when an admin sets [dashboard] enable_action_widgets.
 *
 * loadwidgets.php defines a constant and a function at file scope, so each case
 * runs in its own php process against a directory holding just the dashboard
 * module.
 */
final class DashboardActionWidgetsTest extends TestCase
{
    private static string $root;
    private static string $sandbox;

    public static function setUpBeforeClass(): void
    {
        self::$root = dirname(__DIR__, 2);

        // The dashboard module is a separate install: the core checkout alone
        // has nothing to load.
        if (!is_dir(self::$root . '/Modules/dashboard')) {
            self::markTestSkipped('The dashboard module is not installed');
        }

        // A Modules directory containing only the dashboard module, so the
        // loader does not pull in widgets that expect a database. The module
        // is copied rather than linked so the sandbox also works on platforms
        // without symlinks.
        self::$sandbox = sys_get_temp_dir() . '/emoncms_widget_test_' . getmypid();
        self::copyDirectory(self::$root . '/Modules/dashboard', self::$sandbox . '/Modules/dashboard');
    }

    public static function tearDownAfterClass(): void
    {
        self::removeDirectory(self::$sandbox);
    }

    private static function copyDirectory(string $from, string $to): void
    {
        @mkdir($to, 0777, true);
        foreach (scandir($from) as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $src = $from . '/' . $entry;
            $dst = $to . '/' . $entry;
            if (is_dir($src)) {
                self::copyDirectory($src, $dst);
            } else {
                copy($src, $dst);
            }
        }
    }

    private static function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            if (is_dir($path)) {
                self::removeDirectory($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }

    /**
     * Run the widget loader with the setting at $enabled and return the script
     * tags it emits.
     */
    private function loadWidgets(bool $enabled): string
    {
        $code = sprintf(
            'define("EMONCMS_EXEC",1); $path="/"; ' .
            // Defined by core.php, which the loader is run without here.
            'function load_js($f,$m=true,$mod=false){ echo "<script src=\\"$f\\"></script>\\n"; } ' .
            'function load_css($f,$m=true){ echo "<link href=\\"$f\\">\\n"; } ' .
            '$GLOBALS["settings"]=["dashboard"=>["enable_action_widgets"=>%s]]; ' .
            'chdir(%s); require %s;',
            $enabled ? 'true' : 'false',
            var_export(self::$sandbox, true),
            var_export(self::$root . '/Modules/dashboard/Views/loadwidgets.php', true)
        );

        $output = $this->runPhp($code);
        $this->assertIsString($output);
        return $output;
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
    public function action_widgets_are_not_loaded_by_default(): void
    {
        $output = $this->loadWidgets(false);

        $this->assertStringNotContainsString('button_render.js', $output);
        $this->assertStringNotContainsString('curl_render.js', $output);
        // display widgets are unaffected
        $this->assertStringContainsString('dial_render.js', $output);
    }

    /**
     * A dashboard saved before the setting existed still holds the elements,
     * so they are labelled rather than left as empty boxes.
     */
    #[Test]
    public function disabled_action_widgets_get_a_placeholder(): void
    {
        $output = $this->loadWidgets(false);

        $this->assertStringContainsString('disabledwidgets.js', $output);
        $this->assertStringContainsString('disabled_widgets_init(["button","curl"])', $output);
    }

    #[Test]
    public function no_placeholder_once_enabled(): void
    {
        $output = $this->loadWidgets(true);

        $this->assertStringNotContainsString('disabledwidgets.js', $output);
        $this->assertStringNotContainsString('disabled_widgets_init', $output);
    }

    #[Test]
    public function action_widgets_are_loaded_once_enabled(): void
    {
        $output = $this->loadWidgets(true);

        $this->assertStringContainsString('button_render.js', $output);
        $this->assertStringContainsString('curl_render.js', $output);
        $this->assertStringContainsString('dial_render.js', $output);
    }

    #[Test]
    public function the_setting_ships_disabled(): void
    {
        $ini = parse_ini_file(self::$root . '/default-settings.ini', true, INI_SCANNER_TYPED);
        $this->assertFalse($ini['dashboard']['enable_action_widgets']);

        // default-settings.php assigns $_settings rather than returning it, and
        // refuses to run outside emoncms
        if (!defined('EMONCMS_EXEC')) define('EMONCMS_EXEC', 1);
        require self::$root . '/default-settings.php';
        $this->assertFalse($_settings['dashboard']['enable_action_widgets']);
    }
}
