<?php

namespace App;

enum ActivityType: string
{
    case Call = 'call';
    case WhatsApp = 'whatsapp';
    case Email = 'email';
    case Meeting = 'meeting';
    case Demo = 'demo';
    case Trial = 'trial';
    case FollowUp = 'follow_up';
    case Note = 'note';
    case Document = 'document';
    case Quotation = 'quotation';
    case Agreement = 'agreement';
    case Provisioning = 'provisioning';
    case SystemUpdate = 'system_update';
    case RecordCreated = 'record_created';
    case RecordUpdated = 'record_updated';
    case RecordDeleted = 'record_deleted';

    /**
     * The kinds of entry that mean a person was in touch with the customer, or
     * wrote something down about them. The system's own entries are not.
     *
     * @return list<self>
     */
    public static function personal(): array
    {
        return [self::Call, self::WhatsApp, self::Email, self::Meeting, self::Demo, self::FollowUp, self::Note];
    }
}
