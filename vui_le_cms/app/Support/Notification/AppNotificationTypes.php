<?php

namespace App\Support\Notification;

final class AppNotificationTypes
{
    public const CLOZE_COMPLETED = 'cloze_completed';
    public const AUDIO_APPROVED = 'audio_approved';
    public const AUDIO_REJECTED = 'audio_rejected';
    public const AUDIO_UPLOADED = 'audio_uploaded';
    public const SUGGESTION_SUBMITTED = 'suggestion_submitted';
    public const COMMENT_REPLY = 'comment_reply';
    public const REPORT_SUBMITTED = 'report_submitted';
    public const REPORT_RESOLVED = 'report_resolved';
    public const MODERATION_WARNING = 'moderation_warning';
    public const STREAK_LOST = 'streak_lost';
}
