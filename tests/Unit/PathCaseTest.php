<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * GitHub Actions runs on Linux, where file names are case-sensitive; Windows and XAMPP are not. A path written as
 * tests/fixtures/... passed locally and broke CI from 06F to 06G (prompt 06H), so every literal path is checked
 * here letter for letter.
 */
class PathCaseTest extends TestCase
{
    private const HELPERS = ['base_path' => '', 'resource_path' => 'resources/', 'public_path' => 'public/',
        'database_path' => 'database/', 'app_path' => 'app/'];

    public function test_literal_paths_in_php_match_the_real_file_names_exactly(): void
    {
        $root = dirname(__DIR__, 2);
        $checked = 0;
        foreach (['app', 'config', 'routes', 'database', 'tests'] as $folder) {
            foreach ($this->files($root.'/'.$folder, 'php') as $file) {
                preg_match_all("/\\b(".implode('|', array_keys(self::HELPERS)).")\\(\\s*'([^'\$]+)'\\s*\\)/", file_get_contents($file), $matches, PREG_SET_ORDER);
                foreach ($matches as [, $helper, $path]) {
                    $relative = self::HELPERS[$helper].ltrim($path, '/');
                    if (! file_exists($root.'/'.$relative)) {
                        continue; // Paths created at run time (output folders) are not this test's concern.
                    }
                    $this->assertExactCase($root, $relative, $file);
                    $checked++;
                }
            }
        }
        $this->assertGreaterThan(0, $checked);
    }

    public function test_relative_files_read_by_the_javascript_tests_match_exactly(): void
    {
        $root = dirname(__DIR__, 2);
        foreach ([...$this->files($root.'/tests/Js', 'js'), ...$this->files($root.'/tests/Js', 'mjs')] as $file) {
            preg_match_all("/new URL\\(\\s*'(\\.[^']+)'\\s*,\\s*import\\.meta\\.url\\)/", file_get_contents($file), $matches);
            foreach ($matches[1] as $path) {
                $this->assertExactCase($root, $this->normalize('tests/Js/'.$path), $file);
            }
        }
    }

    private function assertExactCase(string $root, string $relative, string $file): void
    {
        $current = $root;
        foreach (explode('/', trim($relative, '/')) as $part) {
            $names = is_dir($current) ? scandir($current) : [];
            $this->assertContains($part, $names, sprintf('%s refers to "%s", but "%s" is spelled differently on disk.',
                substr($file, strlen($root) + 1), $relative, $part));
            $current .= '/'.$part;
        }
    }

    private function normalize(string $path): string
    {
        $parts = [];
        foreach (explode('/', $path) as $part) {
            if ($part === '..') {
                array_pop($parts);
            } elseif ($part !== '.' && $part !== '') {
                $parts[] = $part;
            }
        }

        return implode('/', $parts);
    }

    /** @return list<string> */
    private function files(string $directory, string $extension): array
    {
        $files = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === $extension) {
                $files[] = str_replace('\\', '/', $file->getPathname());
            }
        }

        return $files;
    }
}
