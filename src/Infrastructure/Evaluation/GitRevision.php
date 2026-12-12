<?php

declare(strict_types=1);

namespace App\Infrastructure\Evaluation;

/**
 * Reads the commit hash without shelling out. The docker image excludes .git,
 * so the evaluation run mounts it read-only when it needs this value.
 */
final readonly class GitRevision
{
    public function __construct(private string $projectDir)
    {
    }

    public function full(): string
    {
        $gitDir = $this->projectDir.'/.git';

        if (is_file($gitDir)) {
            $pointer = trim((string) file_get_contents($gitDir));

            if (!str_starts_with($pointer, 'gitdir: ')) {
                return 'unknown';
            }

            $target = trim(substr($pointer, 8));
            $gitDir = str_starts_with($target, '/') ? $target : $this->projectDir.'/'.$target;
        }

        $headFile = $gitDir.'/HEAD';

        if (!is_file($headFile)) {
            return 'unknown';
        }

        $head = trim((string) file_get_contents($headFile));

        if (!str_starts_with($head, 'ref: ')) {
            return '' === $head ? 'unknown' : $head;
        }

        $ref = trim(substr($head, 5));
        $refFile = $gitDir.'/'.$ref;

        if (is_file($refFile)) {
            $revision = trim((string) file_get_contents($refFile));

            return '' === $revision ? 'unknown' : $revision;
        }

        $packedRefs = $gitDir.'/packed-refs';

        if (is_file($packedRefs)) {
            $lines = file($packedRefs, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

            if (false !== $lines) {
                foreach ($lines as $line) {
                    if (str_starts_with($line, '#') || str_starts_with($line, '^')) {
                        continue;
                    }

                    $parts = explode(' ', $line, 2);

                    if (2 === count($parts) && $parts[1] === $ref) {
                        return $parts[0];
                    }
                }
            }
        }

        return 'unknown';
    }
}
