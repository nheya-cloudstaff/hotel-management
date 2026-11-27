<?php

namespace App\Enums;

enum SyncStatus: string
{
    case Pending = 'pending';
    case Synced = 'synced';
    case RetryRequired = 'retry_required';
}
