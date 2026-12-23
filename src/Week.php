<?php

declare(strict_types=1);

namespace MealPlanner;

/**
 * A week from Monday to Sunday. It holds calendar dates only, with no time or zone, so clock changes can't shift
 * a day. A time zone is only needed to know which week it is now.
 */
final readonly class Week
{
    /** @param \DateTimeImmutable $monday at midnight UTC */
    private function __construct(public \DateTimeImmutable $monday)
    {
    }

    public static function at(\DateTimeImmutable $now, \DateTimeZone $zone): self
    {
        return self::containing(self::date($now->setTimezone($zone)->format('Y-m-d')));
    }

    /** The week that has this date in it, or null if there is no such date. */
    public static function withDate(string $date): ?self
    {
        $day = self::date($date);
        return $day !== null && $day->format('Y-m-d') === $date ? self::containing($day) : null;
    }

    public function next(): self
    {
        return new self($this->monday->modify('+7 days'));
    }

    public function is(self $other): bool
    {
        return $this->key() === $other->key();
    }

    /** The Monday, such as "2026-03-09". */
    public function key(): string
    {
        return $this->monday->format('Y-m-d');
    }

    public function path(): string
    {
        return '/weeks/' . $this->key();
    }

    /** @return array<string, \DateTimeImmutable> Monday to Sunday, keyed by dates such as "2026-03-09" */
    public function days(): array
    {
        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $day = $this->monday->modify("+$i days");
            $days[$day->format('Y-m-d')] = $day;
        }
        return $days;
    }

    /** Such as "9 to 15 March" or "30 March to 5 April". */
    public function label(): string
    {
        $sunday = $this->monday->modify('+6 days');
        $sameMonth = $sunday->format('m') === $this->monday->format('m');
        return $this->monday->format($sameMonth ? 'j' : 'j F') . ' to ' . $sunday->format('j F');
    }

    private static function containing(\DateTimeImmutable $day): self
    {
        return new self($day->modify('-' . ((int) $day->format('N') - 1) . ' days'));
    }

    private static function date(string $date): ?\DateTimeImmutable
    {
        return \DateTimeImmutable::createFromFormat('!Y-m-d', $date, new \DateTimeZone('UTC')) ?: null;
    }
}
