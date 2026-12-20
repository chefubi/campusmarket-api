<?php

namespace Tests\Feature;

use Tests\TestCase;

// Chapters 6.1, 6.4, 6.6: a permanent test that fails if somebody adds an injection-prone call.
// It is the "regression test" for command injection and insecure deserialization (the project has none today).
class ForbiddenFunctionsTest extends TestCase
{
    private const FORBIDDEN = [
        'shell / command execution'   => '/\b(shell_exec|exec|system|passthru|proc_open|popen|pcntl_exec)\s*\(|`[^`\n]*\$/',
        'unserialize on any data'     => '/\bunserialize\s*\(/',
        'eval'                        => '/\beval\s*\(/',
        'raw SQL fragments'           => '/DB::raw\s*\(|(->|::)(selectRaw|orderByRaw|groupByRaw|havingRaw)\s*\(|DB::unprepared\s*\(/',
        // First argument of a raw query: a literal followed by a dot, a variable, sprintf, or "text with $variable".
        'SQL built by concatenation'  => '/(whereRaw|DB::select|DB::statement|DB::insert|DB::update|DB::delete)\s*\(\s*(("[^"]*"|\'[^\']*\')\s*\.|\$|sprintf|"[^"]*\$)/',
        'debug output left in code'   => '/\b(dd|dump|var_dump|print_r|var_export)\s*\(/',
    ];

    public static function violationsIn(string $code): array
    {
        $found = [];
        foreach (self::FORBIDDEN as $name => $pattern) {
            if (preg_match($pattern, $code)) {
                $found[] = $name;
            }
        }

        return $found;
    }

    public function test_the_scanner_really_detects_bad_code(): void
    {
        $this->assertContains('shell / command execution', self::violationsIn("shell_exec('ping ' . \$host);"));
        $this->assertContains('unserialize on any data', self::violationsIn('$p = unserialize($_COOKIE["prefs"]);'));
        $this->assertContains('SQL built by concatenation', self::violationsIn('DB::select("SELECT * FROM t WHERE a = " . $x);'));
        $this->assertContains('raw SQL fragments', self::violationsIn('Listing::orderByRaw($sort);'));
        $this->assertContains('SQL built by concatenation', self::violationsIn('DB::select("SELECT * FROM t WHERE a = $x");'));
        $this->assertContains('SQL built by concatenation', self::violationsIn('$q->whereRaw($sql);'));
        $this->assertSame([], self::violationsIn("DB::select('SELECT id FROM t WHERE a = ?', [\$x]);"));
        $this->assertSame([], self::violationsIn('$q->whereRaw("title LIKE ? ESCAPE \'!\'", [\'%\' . $term . \'%\']);'));
    }

    public function test_application_code_contains_no_forbidden_call(): void
    {
        $files = [];
        foreach ([app_path(), base_path('routes'), base_path('bootstrap'), database_path()] as $dir) {
            if (! is_dir($dir)) {
                continue;
            }
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() === 'php' && ! str_contains($file->getPathname(), 'cache')) {
                    $files[] = $file->getPathname();
                }
            }
        }
        $this->assertNotEmpty($files);

        $problems = [];
        foreach ($files as $path) {
            foreach (self::violationsIn((string) file_get_contents($path)) as $name) {
                $problems[] = $name . ' in ' . str_replace(base_path() . DIRECTORY_SEPARATOR, '', $path);
            }
        }

        $this->assertSame([], $problems, implode("\n", $problems));
    }

    public function test_no_view_prints_unescaped_html(): void
    {
        $views = resource_path('views');
        $bad = [];
        if (is_dir($views)) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($views, \FilesystemIterator::SKIP_DOTS)) as $file) {
                if (str_contains((string) file_get_contents($file->getPathname()), '{!!')) {
                    $bad[] = $file->getPathname();
                }
            }
        }

        $this->assertSame([], $bad);
    }
}
