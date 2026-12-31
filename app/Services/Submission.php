<?php

namespace App\Services;

use App\Enums\SubmissionResult;
use App\Models\TradeRecordVersion;

final readonly class Submission
{
    public function __construct(
        public SubmissionResult $result,
        public string $message,
        /** Versi yang dibuat, atau versi lama yang membuatnya duplikat/konflik. */
        public ?TradeRecordVersion $version = null,
    ) {}
}
