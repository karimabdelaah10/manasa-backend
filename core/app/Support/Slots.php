<?php

namespace App\Support;

/** a council's weekly slots: [{day: 0-6 (0 = Sunday), time: "18:00", duration: minutes}], in the teacher's time zone */
class Slots
{
    public static function rules(string $key = 'slots'): array
    {
        return [
            $key => ['required', 'array', 'min:1', 'max:21'],
            "$key.*.day" => ['required', 'integer', 'between:0,6'],
            "$key.*.time" => ['required', 'date_format:H:i'],
            "$key.*.duration" => ['required', 'integer', 'between:15,240'],
        ];
    }

    public static function attributes(string $key = 'slots'): array
    {
        return ["$key.*.day" => 'اليوم', "$key.*.time" => 'الوقت', "$key.*.duration" => 'المدة'];
    }

    /** clean, typed, ordered by day then time; null when two rows are the same day and time */
    public static function normalize(array $slots): ?array
    {
        $clean = collect($slots)->map(fn ($s) => [
            'day' => (int) $s['day'],
            'time' => (string) $s['time'],
            'duration' => (int) $s['duration'],
        ])->sortBy(fn ($s) => sprintf('%d %s', $s['day'], $s['time']))->values();

        if ($clean->unique(fn ($s) => $s['day'].' '.$s['time'])->count() !== $clean->count()) {
            return null;
        }

        return $clean->all();
    }

    public static function describe(array $slot): string
    {
        return Labels::DAYS[$slot['day']].' '.$slot['time'].' · '.$slot['duration'].' دقيقة';
    }
}
