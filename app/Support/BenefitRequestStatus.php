<?php

namespace App\Support;

enum BenefitRequestStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Paid = 'paid';
    case Cancelled = 'cancelled';

    public const REQUEST_STATUSES = [self::Submitted->value, self::Approved->value, self::Rejected->value, self::Paid->value, self::Cancelled->value];

    public const ALL_STATUSES = [self::Draft->value, ...self::REQUEST_STATUSES];
}
