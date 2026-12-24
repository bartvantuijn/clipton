<?php

namespace App\Services;

class HighlightDetector
{
    public function select(array $audio, array $motion, int $duration, int $length, int $limit, int $spacing, array $excluded = []): array
    {
        $length = min($duration, $length);
        $scores = [];
        $signals = [];

        // A spoken reaction can trail the visible event by a second or two.
        $sound = [];
        foreach ($audio as $second => $level) {
            $rise = $level - $this->baseline($audio, $second, $level);
            $sound[$second] = $level > -55 ? min(1, max(0, $rise - 3) / 18) : 0;
        }

        foreach ($motion as $second => $change) {
            if ($second >= $duration) {
                break;
            }

            // Scale visual changes against the last 16 seconds of this game.
            $baseline = $this->baseline($motion, $second, $change);
            $visual = $second < 2 ? 0 : min(1, max(0, $change - $baseline - 2) / max(12, $baseline * 1.5));
            $reaction = $sound[$second] ?? 0;
            if ($visual >= 0.1) {
                $reaction = max($reaction, 0.85 * ($sound[$second + 1] ?? 0), 0.7 * ($sound[$second + 2] ?? 0));
            }
            if ($reaction + $visual < 0.1) {
                continue;
            }

            $scores[$second] = $reaction + $visual;
            $signals[$second] = $reaction && $visual ? 'Sound and motion' : ($reaction ? 'Audio rise' : 'Visual change');
        }

        arsort($scores);
        $clips = [];
        foreach ($scores as $second => $score) {
            $start = max(0, min($duration - $length, $second - intdiv($length, 2)));
            foreach ($excluded as $existing) {
                if ($start < $existing['start'] + $existing['duration'] && $start + $length > $existing['start']) {
                    continue 2;
                }
            }

            foreach ($clips as $clip) {
                if (abs($start - $clip['start']) < max($spacing, $length)) {
                    continue 2;
                }
            }

            $clips[] = ['peak' => $second, 'start' => $start, 'duration' => $length, 'signal' => $signals[$second]];
            if (count($clips) >= $limit) {
                break;
            }
        }

        return $clips;
    }

    private function baseline(array $samples, int $second, float $fallback): float
    {
        if (! $second || ! $samples) {
            return $fallback;
        }

        $window = array_slice($samples, max(0, $second - 16), min(16, $second));
        sort($window);

        return $window[intdiv(count($window), 2)] ?? $fallback;
    }
}
