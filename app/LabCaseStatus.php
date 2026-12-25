<?php

namespace App;

enum LabCaseStatus: string
{
    case Draft = 'draft';
    case Requested = 'requested';
    case Accepted = 'accepted';
    case Design = 'design';
    case InProduction = 'in_production';
    case QualityCheck = 'quality_check';
    case ReadyForDelivery = 'ready_for_delivery';
    case Dispatched = 'dispatched';
    case Delivered = 'delivered';
    case Trial = 'trial';
    case TrialAccepted = 'trial_accepted';
    case Fitted = 'fitted';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
}
