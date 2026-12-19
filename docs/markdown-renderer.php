<?php
declare(strict_types=1);

/** Render the Markdown subset used by the internal docs pages. */
function docs_render_markdown(string $markdown): string
{
    $lines = preg_split('/\R/u', trim($markdown)) ?: [];
    $html = '';
    $paragraph = [];
    $listType = null;

    $inline = static function (string $text): string {
        $escaped = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $escaped = preg_replace('/`([^`]+)`/u', '<code>$1</code>', $escaped) ?? $escaped;
        return preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', $escaped) ?? $escaped;
    };
    $flushParagraph = static function () use (&$paragraph, &$html, $inline): void {
        if ($paragraph !== []) {
            $html .= '<p>' . $inline(implode(' ', $paragraph)) . '</p>';
            $paragraph = [];
        }
    };
    $closeList = static function () use (&$listType, &$html): void {
        if ($listType !== null) {
            $html .= '</' . $listType . '>';
            $listType = null;
        }
    };

    for ($i = 0, $count = count($lines); $i < $count; $i++) {
        $line = trim($lines[$i]);
        if ($line === '') {
            $flushParagraph();
            $closeList();
            continue;
        }
        if (str_starts_with($line, '|')) {
            $flushParagraph();
            $closeList();
            $rows = [];
            while ($i < $count && str_starts_with(trim($lines[$i]), '|')) {
                $rows[] = array_map('trim', explode('|', trim(trim($lines[$i]), "| \t")));
                $i++;
            }
            $i--;
            if ($rows !== []) {
                $html .= '<div class="docs-markdown-table-wrap"><table><thead><tr>';
                foreach ($rows[0] as $cell) {
                    $html .= '<th scope="col">' . $inline($cell) . '</th>';
                }
                $html .= '</tr></thead><tbody>';
                foreach (array_slice($rows, 1) as $row) {
                    if ($row !== [] && count(array_filter($row, static fn(string $cell): bool => preg_match('/^:?-{3,}:?$/', $cell) === 1)) === count($row)) {
                        continue;
                    }
                    $html .= '<tr>';
                    foreach ($rows[0] as $index => $_header) {
                        $html .= '<td>' . $inline($row[$index] ?? '') . '</td>';
                    }
                    $html .= '</tr>';
                }
                $html .= '</tbody></table></div>';
            }
            continue;
        }
        if (preg_match('/^(#{1,4})\s+(.+)$/u', $line, $heading) === 1) {
            $flushParagraph();
            $closeList();
            $level = strlen($heading[1]);
            $html .= '<h' . $level . '>' . $inline($heading[2]) . '</h' . $level . '>';
            continue;
        }
        if (preg_match('/^[-*]\s+(.+)$/u', $line, $item) === 1 || preg_match('/^\d+\.\s+(.+)$/u', $line, $item) === 1) {
            $flushParagraph();
            $type = preg_match('/^\d+\./u', $line) === 1 ? 'ol' : 'ul';
            if ($listType !== $type) {
                $closeList();
                $html .= '<' . $type . '>';
                $listType = $type;
            }
            $html .= '<li>' . $inline($item[1]) . '</li>';
            continue;
        }
        $closeList();
        $paragraph[] = $line;
    }
    $flushParagraph();
    $closeList();
    return $html;
}
