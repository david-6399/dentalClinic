<?php

namespace App\Support;

final class NotificationPreferences
{
    public const ONLINE_BOOKING = 'new_online_booking';

    public const CONTACT_MESSAGE = 'new_contact_message';

    public const APPOINTMENT_CANCELLED = 'appointment_cancelled';

    public const APPOINTMENT_STARTING_SOON = 'appointment_starting_soon';

    public const SCHEDULE_CONFLICT = 'schedule_conflict';

    public const DAILY_SUMMARY = 'daily_summary';

    public static function defaults(): array
    {
        return [
            self::ONLINE_BOOKING => true,
            self::CONTACT_MESSAGE => false,
            self::APPOINTMENT_CANCELLED => false,
            self::APPOINTMENT_STARTING_SOON => false,
            self::SCHEDULE_CONFLICT => true,
            self::DAILY_SUMMARY => false,
        ];
    }
}
