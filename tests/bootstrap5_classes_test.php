<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

declare(strict_types=1);

namespace mod_confprogram;

use advanced_testcase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * Moodle 5.2 and 5.3 use Bootstrap 5: the plugin's markup carries no Bootstrap 4 class
 * (mr-2, ml-2, form-inline, sr-only, badge-secondary ...), which no longer styles anything
 * and which Behat's --scss-deprecations check can fail on (preflight 2026-12-06, 6g).
 *
 * @package    mod_confprogram
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class bootstrap5_classes_test extends advanced_testcase {
    /**
     * Class names in PHP class attributes, templates and AMD sources, checked against the
     * Bootstrap 4 names that Bootstrap 5 renamed or dropped.
     */
    public function test_no_bootstrap4_classes(): void {
        $root = dirname(__DIR__);
        $files = array_merge(
            glob($root . '/*.php'),
            $this->files_in($root . '/classes', 'php'),
            $this->files_in($root . '/templates', 'mustache'),
            $this->files_in($root . '/amd/src', 'js')
        );
        $bs4 = '~^((m|p)[lr]-(sm-|md-|lg-)?[0-5]|sr-only(-focusable)?|form-inline|form-row|no-gutters|'
            . 'badge-(primary|secondary|success|danger|warning|info|light|dark|pill)|custom-(select|control|'
            . 'checkbox|radio|switch|file|range)(-.*)?|font-weight-.*|font-italic|float-(left|right)|'
            . 'text-(left|right)|btn-block|input-group-(append|prepend)|close)$~';
        $found = [];
        foreach ($files as $file) {
            $source = file_get_contents($file);
            // Class attribute values, from html_writer attribute arrays and from markup.
            preg_match_all("~'class'\s*=>\s*'([^']*)'|class=\"([^\"{]*)\"~", $source, $matches, PREG_SET_ORDER);
            foreach ($matches as $match) {
                foreach (preg_split('~\s+~', trim($match[1] . ' ' . ($match[2] ?? ''))) as $class) {
                    if ($class !== '' && preg_match($bs4, $class)) {
                        $found[] = substr($file, strlen($root) + 1) . ': ' . $class;
                    }
                }
            }
        }
        $this->assertSame([], $found);
    }

    /**
     * Files with one extension under a directory, recursively.
     *
     * @param string $dir The directory
     * @param string $extension The extension, without the dot
     * @return string[]
     */
    private function files_in(string $dir, string $extension): array {
        if (!is_dir($dir)) {
            return [];
        }
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->getExtension() === $extension) {
                $files[] = $file->getPathname();
            }
        }
        return $files;
    }
}
