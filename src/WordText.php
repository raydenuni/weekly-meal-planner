<?php

declare(strict_types=1);

namespace MealPlanner;

/** Takes the text out of a Word file (.docx), which is a zip file with the text in one part of it. */
final class WordText
{
    private const MAX_SIZE = 20_000_000;

    /** @return string empty if it can't be read */
    public static function from(string $bytes): string
    {
        if (!class_exists(\ZipArchive::class)) {
            error_log("Word files can't be read: the PHP extension zip is missing.");
            return '';
        }
        $path = tempnam(sys_get_temp_dir(), 'recipe');
        try {
            file_put_contents($path, $bytes);
            $zip = new \ZipArchive();
            if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
                return '';
            }
            $xml = (string) $zip->getFromName('word/document.xml', self::MAX_SIZE);
            $zip->close();
        } finally {
            unlink($path);
        }
        // Tabs also appear in a paragraph's settings, where they aren't text.
        preg_match_all('~<w:t(?:\s[^>]*)?>([^<]*)</w:t>|<w:(tab|br|cr)(?:\s[^>]*)?/>|</w:(p)>|<w:tabs>.*?</w:tabs>~s', mb_scrub($xml, 'UTF-8'), $matches, PREG_SET_ORDER);
        $text = '';
        foreach ($matches as $match) {
            $text .= match (true) {
                isset($match[3]) => "\n",
                isset($match[2]) => $match[2] === 'tab' ? ' ' : "\n",
                default => html_entity_decode($match[1] ?? '', ENT_QUOTES | ENT_XML1, 'UTF-8'),
            };
        }
        return trim($text);
    }
}
