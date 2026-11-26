<?php

declare(strict_types=1);

namespace App\AI;

interface ReplyProvider
{
    /**
     * @throws ProviderTimeoutException
     * @throws ProviderFailedException
     */
    public function generate(ReplyRequest $request): ReplyResult;

    /**
     * The model id this provider calls, recorded on each Generation.
     */
    public function model(): string;
}
