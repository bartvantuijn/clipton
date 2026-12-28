<?php

namespace App\Services;

use RuntimeException;
use Symfony\Component\Process\Process;

class VideoProcessor
{
    private const INPUT = ['-protocol_whitelist', 'file', '-format_whitelist', 'matroska,webm,mov,mp4,m4a,3gp,3g2,mj2'];

    public function inspect(string $path): array
    {
        $output = $this->run(['ffprobe', '-v', 'error', ...self::INPUT, '-show_entries', 'format=duration:stream=codec_type,duration,width,height:stream_disposition=attached_pic', '-of', 'json', $path]);
        $info = json_decode($output, true, flags: JSON_THROW_ON_ERROR);
        $streams = collect($info['streams']);
        $video = $streams->firstWhere('codec_type', 'video');
        $duration = (int) ($video['duration'] ?? $info['format']['duration'] ?? 0);
        if (! $video || $video['disposition']['attached_pic'] || $duration < 1 || $duration > 86400) {
            throw new RuntimeException('Invalid recording or unsupported duration.');
        }

        return [$duration, $streams->contains('codec_type', 'audio')];
    }

    public function samples(string $path, int $duration, bool $audio): array
    {
        $filter = $audio
            ? ['-vn', '-af', 'aresample=16000:async=1:first_pts=0,asetnsamples=n=16000:p=0,astats=metadata=1:reset=1,ametadata=print:key=lavfi.astats.Overall.RMS_level:file=-']
            : ['-an', '-vf', 'fps=1:start_time=0,scale=160:90,format=yuv420p,signalstats,metadata=print:key=lavfi.signalstats.YDIF:file=-'];

        $output = $this->run(['ffmpeg', '-v', 'error', ...self::INPUT, '-i', $path, '-t', (string) $duration, '-map', $audio ? '0:a:0' : '0:v:0', ...$filter, '-f', 'null', '-']);
        preg_match_all('/^lavfi\.[^=\n]+=([^\n]+)/m', $output, $matches);
        if (! $audio && ! $matches[1]) {
            throw new RuntimeException('No video samples decoded.');
        }

        return array_map(fn ($value) => is_numeric($value) ? (float) $value : -90.0, $matches[1]);
    }

    public function frames(string $path, array $moment, string $profile): array
    {
        $frames = [];
        // Fast plays need close samples. Slower games benefit from more context.
        $radius = match ($profile) {
            'rocket_league', 'racing', 'shooter' => 2,
            'strategy', 'creative', 'general' => 0.3 * $moment['duration'],
            default => 3,
        };
        $radius = min($radius, 0.3 * $moment['duration']);
        $end = $moment['start'] + $moment['duration'] - 0.15;
        $center = max($moment['start'] + $radius, min($moment['peak'], $end - $radius));
        foreach ([$center - $radius, $center, $center + $radius] as $time) {
            $frame = $this->run(['ffmpeg', '-v', 'error', '-ss', (string) $time, ...self::INPUT, '-i', $path,
                '-map', '0:v:0', '-frames:v', '1', '-vf', 'scale=768:768:force_original_aspect_ratio=decrease',
                '-q:v', '5', '-c:v', 'mjpeg', '-f', 'image2pipe', 'pipe:1']);
            if ($frame === '') {
                throw new RuntimeException('Missing video frame.');
            }
            $frames[] = $frame;
        }

        return $frames;
    }

    public function thumbnail(string $path, int $duration): string
    {
        $frame = (new Process(['ffmpeg', '-v', 'error', '-threads', '1', '-ss', (string) ($duration / 2),
            ...self::INPUT, '-i', $path, '-map', '0:v:0', '-frames:v', '1', '-vf', 'scale=360:-2',
            '-threads', '1', '-q:v', '4', '-c:v', 'mjpeg', '-f', 'image2pipe', 'pipe:1']))
            ->setTimeout(15)->mustRun()->getOutput();
        if ($frame === '') {
            throw new RuntimeException('Missing thumbnail frame.');
        }

        return $frame;
    }

    public function trim(string $source, string $target, int $start, int $duration): void
    {
        (new Process(['ffmpeg', '-v', 'error', '-ss', (string) $start, ...self::INPUT, '-i', $source,
            '-t', (string) $duration, '-map', '0:v:0', '-map', '0:a:0?', '-c:v', 'libx264', '-preset', 'veryfast',
            '-crf', '20', '-pix_fmt', 'yuv420p', '-c:a', 'aac', '-b:a', '160k', '-movflags', '+faststart', $target]))
            ->setTimeout(180)->mustRun();
        $this->inspect($target);
    }

    public function render(string $path, string $target, int $start, int $duration): void
    {
        // Keep the entire frame in view over a low-resolution blurred background.
        $filter = '[0:v:0]fps=30,split[fg][bg];'
            . '[bg]scale=270:480:force_original_aspect_ratio=increase,crop=270:480,boxblur=10:2,scale=1080:1920,setsar=1[back];'
            . '[fg]scale=1080:1920:force_original_aspect_ratio=decrease:force_divisible_by=2,setsar=1[front];'
            . '[back][front]overlay=(W-w)/2:(H-h)/2,format=yuv420p[v]';
        $temp = $target . '.partial.mp4';

        try {
            $this->run(['ffmpeg', '-y', '-v', 'error', '-ss', (string) $start, ...self::INPUT, '-i', $path, '-t', (string) $duration,
                '-filter_complex', $filter, '-map', '[v]', '-map', '0:a:0?', '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '22',
                '-c:a', 'aac', '-b:a', '160k', '-movflags', '+faststart', $temp]);
            $this->inspect($temp);
            if (! rename($temp, $target)) {
                throw new RuntimeException('Could not save clip.');
            }
        } finally {
            if (is_file($temp)) {
                unlink($temp);
            }
        }
    }

    private function run(array $command): string
    {
        return (new Process($command))->setTimeout(9000)->mustRun()->getOutput();
    }
}
