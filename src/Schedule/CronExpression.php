<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Schedule;

/**
 * Standard five-field cron ("minute hour day month weekday") with *, lists, ranges, steps and the names of months and
 * weekdays. Also @hourly, @daily, @weekly, @monthly.
 */
final class CronExpression
{
    private const ALIASES = ['@hourly' => '0 * * * *', '@daily' => '0 0 * * *', '@midnight' => '0 0 * * *', '@weekly' => '0 0 * * 0', '@monthly' => '0 0 1 * *', '@yearly' => '0 0 1 1 *', '@annually' => '0 0 1 1 *'];
    private const RANGES = [[0, 59], [0, 23], [1, 31], [1, 12], [0, 7]];
    private const NAMES = [
        3 => ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12],
        4 => ['sun' => 0, 'mon' => 1, 'tue' => 2, 'wed' => 3, 'thu' => 4, 'fri' => 5, 'sat' => 6],
    ];

    /** @var list<list<int>> */
    private array $fields;

    private bool $anyDay;

    private bool $anyWeekday;

    public function __construct(string $expression)
    {
        $expression = strtolower(trim($expression));
        $expression = self::ALIASES[$expression] ?? $expression;
        $parts = preg_split('/\s+/', $expression) ?: [];
        if (\count($parts) !== 5) {
            throw new \InvalidArgumentException('A schedule needs five parts: minute hour day month weekday, e.g. "0 6 * * 1-5".');
        }
        $this->anyDay = $parts[2] === '*' || $parts[2] === '?';
        $this->anyWeekday = $parts[4] === '*' || $parts[4] === '?';
        $this->fields = [];
        foreach ($parts as $i => $part) {
            $this->fields[] = $this->parse($part, $i);
        }
        $this->fields[4] = array_values(array_unique(array_map(static fn ($d) => $d === 7 ? 0 : $d, $this->fields[4])));
    }

    public static function isValid(string $expression): bool
    {
        try {
            new self($expression);

            return true;
        } catch (\InvalidArgumentException) {
            return false;
        }
    }

    public function matches(\DateTimeInterface $time): bool
    {
        [$minute, $hour, $day, $month, $weekday] = array_map('intval', explode(' ', $time->format('i G j n w')));
        if (!\in_array($minute, $this->fields[0], true) || !\in_array($hour, $this->fields[1], true) || !\in_array($month, $this->fields[3], true)) {
            return false;
        }
        $dayOk = \in_array($day, $this->fields[2], true);
        $weekdayOk = \in_array($weekday, $this->fields[4], true);

        // as in cron: when both day and weekday are restricted, either one is enough
        return match (true) {
            $this->anyDay && $this->anyWeekday => true,
            $this->anyDay => $weekdayOk,
            $this->anyWeekday => $dayOk,
            default => $dayOk || $weekdayOk,
        };
    }

    /** Whether the schedule had a due minute after $after, up to and including $now (at most 2 days are checked). */
    public function wasDueBetween(\DateTimeInterface $after, \DateTimeInterface $now): bool
    {
        $start = max($after->getTimestamp() + 60, $now->getTimestamp() - 2 * 86400);
        $start -= $start % 60;
        $zone = $now->getTimezone();
        for ($t = $start; $t <= $now->getTimestamp(); $t += 60) {
            if ($this->matches((new \DateTimeImmutable('@'.$t))->setTimezone($zone))) {
                return true;
            }
        }

        return false;
    }

    /** @return list<int> */
    private function parse(string $part, int $index): array
    {
        [$min, $max] = self::RANGES[$index];
        $values = [];
        foreach (explode(',', $part) as $item) {
            $step = 1;
            if (str_contains($item, '/')) {
                [$item, $stepText] = explode('/', $item, 2);
                if (!ctype_digit($stepText) || (int) $stepText < 1) {
                    throw new \InvalidArgumentException(\sprintf('"%s" is not a valid step.', $stepText));
                }
                $step = (int) $stepText;
            }
            if ($item === '*' || $item === '?') {
                [$from, $to] = [$min, $max];
            } elseif (str_contains($item, '-')) {
                [$fromText, $toText] = explode('-', $item, 2);
                [$from, $to] = [$this->value($fromText, $index), $this->value($toText, $index)];
            } else {
                $from = $this->value($item, $index);
                $to = $step > 1 ? $max : $from;
            }
            if ($from < $min || $to > $max || $from > $to) {
                throw new \InvalidArgumentException(\sprintf('"%s" is out of range (%d-%d).', $part, $min, $max));
            }
            for ($v = $from; $v <= $to; $v += $step) {
                $values[] = $v;
            }
        }

        return array_values(array_unique($values));
    }

    private function value(string $text, int $index): int
    {
        if (isset(self::NAMES[$index][$text])) {
            return self::NAMES[$index][$text];
        }
        if (!ctype_digit($text)) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not a number.', $text));
        }

        return (int) $text;
    }
}
