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

namespace mod_confprogram\local;

/**
 * Plain text that people typed (an abstract, a long-text field), shown as HTML paragraphs.
 *
 * Each block of text between blank lines becomes its own <p>, so paragraph styles, such as an
 * accessibility tool's line-width limit, apply to it (owner, 2026-12-13: abstracts "are appearing
 * in a div, but they're not appearing with the paragraphs in p tags").
 *
 * @package    mod_confprogram
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class text {
    /**
     * Turns typed plain text into paragraphs: blank lines (any line endings, lines of only
     * spaces count as blank) separate paragraphs, each in its own <p>; a single line break inside
     * a paragraph becomes <br>. The text is escaped once with s(), so none of it is read as HTML.
     *
     * @param string $text Plain text, not escaped
     * @return string HTML, or '' when the text is empty or only whitespace
     */
    public static function paragraphs(string $text): string {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $html = '';
        foreach (preg_split('/\n[ \t]*\n\s*/', trim($text)) as $paragraph) {
            $paragraph = trim($paragraph);
            if ($paragraph === '') {
                continue;
            }
            $lines = array_map(static fn(string $line): string => s(trim($line)), explode("\n", $paragraph));
            $html .= '<p>' . implode('<br>', $lines) . '</p>';
        }
        return $html;
    }
}
