<?php

declare(strict_types=1);

namespace App\Domain\Enum;

enum Category: string
{
    case Billing = 'billing';
    case TechnicalIssue = 'technical_issue';
    case AccountAccess = 'account_access';
    case FeatureRequest = 'feature_request';
    case Other = 'other';
}
