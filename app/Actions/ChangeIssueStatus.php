<?php

namespace App\Actions;

use App\Enums\IssueStatus;
use App\Models\Issue;
use Carbon\CarbonInterface;

class ChangeIssueStatus
{
    public function handle(Issue $issue, IssueStatus $status, ?CarbonInterface $now = null): Issue
    {
        $issue->status = $status;
        $issue->resolved_at = $status === IssueStatus::Resolved ? ($now ?? now()) : null;
        $issue->save();

        return $issue;
    }
}
