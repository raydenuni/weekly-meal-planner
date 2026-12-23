<?php

declare(strict_types=1);

namespace MealPlanner;

/** The kinds of file in the Drive folder that the app can read a recipe from. */
enum FileType: string
{
    case GoogleDoc = 'google-doc';
    case Pdf = 'pdf';
    case Word = 'word';

    public function mimeType(): string
    {
        return match ($this) {
            self::GoogleDoc => 'application/vnd.google-apps.document',
            self::Pdf => 'application/pdf',
            self::Word => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        };
    }

    public static function fromMimeType(string $mimeType): self
    {
        foreach (self::cases() as $type) {
            if ($type->mimeType() === $mimeType) {
                return $type;
            }
        }
        throw new \ValueError("Unexpected file type: $mimeType");
    }

    /** The file's name as a recipe's name. Printed web pages are called things like "Bean Stew Recipe.pdf". */
    public function tidyName(string $name): string
    {
        $tidy = match ($this) {
            self::GoogleDoc => $name,
            self::Pdf => preg_replace('~(?:\s+recipe)?\s*(?:\.pdf)?\s*$~iuD', '', $name),
            self::Word => preg_replace('~\.docx\s*$~iuD', '', $name),
        };
        return $tidy === null || trim($tidy) === '' ? $name : $tidy;
    }

    /** Where the original opens. */
    public function link(string $driveId): string
    {
        $id = rawurlencode($driveId);
        return $this === self::GoogleDoc ? "https://docs.google.com/document/d/$id/edit" : "https://drive.google.com/file/d/$id/view";
    }
}
