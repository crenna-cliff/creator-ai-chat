<?php

declare(strict_types=1);

namespace App\AI;

/**
 * Scores one reply against the eval rubric. Only used by the eval command, never in the chat path.
 */
interface Judge
{
    /**
     * @throws ProviderTimeoutException
     * @throws ProviderFailedException
     */
    public function score(JudgeInput $input): JudgeScores;

    /**
     * The judge model id, recorded in the eval report.
     */
    public function model(): string;
}
