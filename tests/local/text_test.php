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

namespace mod_confprogram\local;

use advanced_testcase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for \mod_confprogram\local\text::paragraphs(): typed text shown as real <p> paragraphs, so
 * line-width settings for paragraphs apply to it (owner, 2026-12-13).
 *
 * @package    mod_confprogram
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(text::class)]
final class text_test extends advanced_testcase {
    /**
     * Texts and the HTML they become.
     *
     * @return array
     */
    public static function paragraph_cases(): array {
        return [
            'one line'           => ['One line.', '<p>One line.</p>'],
            'two paragraphs'     => ["First.\n\nSecond.", '<p>First.</p><p>Second.</p>'],
            'crlf and blanks'    => ["First.\r\n\r\n\r\nSecond.\r\n", '<p>First.</p><p>Second.</p>'],
            'old mac endings'    => ["First.\r\rSecond.", '<p>First.</p><p>Second.</p>'],
            'blank line spaces'  => ["First.\n  \t\nSecond.", '<p>First.</p><p>Second.</p>'],
            'single newline'     => ["Line one\nline two", '<p>Line one<br>line two</p>'],
            'escaped once'       => ["D'Arcy & <b>bold</b>", '<p>D&#039;Arcy &amp; &lt;b&gt;bold&lt;/b&gt;</p>'],
            'already an entity'  => ['&amp;', '<p>&amp;amp;</p>'],
            'empty'              => ['', ''],
            'only whitespace'    => [" \n\r\n\t ", ''],
            'outer space kept out' => ["\n\n  Text  \n\n", '<p>Text</p>'],
        ];
    }

    /**
     * Each case becomes the expected paragraphs.
     *
     * @param string $text The typed text
     * @param string $expected The HTML
     */
    #[DataProvider('paragraph_cases')]
    public function test_paragraphs(string $text, string $expected): void {
        $this->assertSame($expected, text::paragraphs($text));
    }
}
