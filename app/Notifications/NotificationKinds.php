<?php

namespace App\Notifications;

/**
 * Every kind of notification Overlabels sends, with its default tone, where it
 * goes unless the streamer says otherwise, and the shape of its `details`.
 *
 * A new kind is one entry here. The kind says what a notification IS, the tone
 * how it FEELS; a sender may pick another tone, except that red (`removal`)
 * belongs to removal and ban notices alone, so red always means serious.
 *
 * Sales-like kinds (special offers, kit sales) are not here because nothing
 * sends them yet. When one is added it defaults to OFF everywhere: it could
 * fairly read as advertising nobody asked for.
 */
final class NotificationKinds
{
    public const string REMOVAL_NOTICE = 'removal_notice';

    public const string BAN_NOTICE = 'ban_notice';

    public const string PROBLEM = 'problem';

    public const string SUCCESS = 'success';

    public const string PRODUCT_UPDATE = 'product_update';

    public const string UNFINISHED_SETUP = 'unfinished_setup';

    public const string NEWS = 'news';

    public const string ANNOUNCEMENT = 'announcement';

    public const string INSTALLABLE = 'installable';

    public const string IN_APP = 'in_app';

    public const string DISCORD = 'discord';

    /** @var list<string> */
    public const array DESTINATIONS = [self::IN_APP, self::DISCORD];

    /** @var list<string> */
    public const array TONES = ['updated', 'success', 'problem', 'removal', 'news', 'neutral'];

    /**
     * Kinds that are the record of a moderation decision: never pruned, never
     * deletable by their owner, always in-app. They go only with the account.
     *
     * @var list<string>
     */
    public const array KEPT = [self::REMOVAL_NOTICE, self::BAN_NOTICE];

    public const int PRUNE_AFTER_DAYS = 90;

    /**
     * label: the row on /settings/notifications.
     * tone: the default tone.
     * defaults: destination => on by default.
     * locked: destinations the streamer cannot switch off.
     * details: validation rules for the `details` block, keyed by field. A key
     * not listed here is refused, so every kind has a schema, even an empty one.
     *
     * @var array<string, array{label: string, tone: string, defaults: array<string, bool>, locked: list<string>, details: array<string, string>}>
     */
    public const array KINDS = [
        self::REMOVAL_NOTICE => [
            'label' => 'Removal notices',
            'tone' => 'removal',
            'defaults' => [self::IN_APP => true, self::DISCORD => false],
            'locked' => [self::IN_APP],
            'details' => [
                'action' => 'required|string|in:removed,hidden,disabled',
                'subject' => 'required|string|max:200',
                'rule' => 'required|string|max:300',
                'facts' => 'required|string|max:5000',
            ],
        ],
        self::BAN_NOTICE => [
            'label' => 'Ban notices',
            'tone' => 'removal',
            'defaults' => [self::IN_APP => true, self::DISCORD => false],
            'locked' => [self::IN_APP],
            'details' => [
                'rule' => 'required|string|max:300',
                'facts' => 'required|string|max:5000',
                'until' => 'nullable|date',
            ],
        ],
        self::PROBLEM => [
            'label' => 'Problems',
            'tone' => 'problem',
            'defaults' => [self::IN_APP => true, self::DISCORD => false],
            'locked' => [],
            'details' => [],
        ],
        self::SUCCESS => [
            'label' => 'Successes',
            'tone' => 'success',
            'defaults' => [self::IN_APP => true, self::DISCORD => false],
            'locked' => [],
            'details' => [],
        ],
        self::PRODUCT_UPDATE => [
            'label' => 'Product updates',
            'tone' => 'updated',
            'defaults' => [self::IN_APP => true, self::DISCORD => false],
            'locked' => [],
            'details' => [
                'product' => 'required|string|max:100',
                'version' => 'required|integer|min:1',
            ],
        ],
        // A product installed a day ago with a step still open (ProductSetupNotices).
        self::UNFINISHED_SETUP => [
            'label' => 'Unfinished product setups',
            'tone' => 'problem',
            'defaults' => [self::IN_APP => true, self::DISCORD => false],
            'locked' => [],
            'details' => [
                'product' => 'required|string|max:100',
            ],
        ],
        self::NEWS => [
            'label' => 'News from /updates',
            'tone' => 'news',
            'defaults' => [self::IN_APP => true, self::DISCORD => false],
            'locked' => [],
            'details' => [
                'update_id' => 'required|integer|min:1',
            ],
        ],
        self::ANNOUNCEMENT => [
            'label' => 'Announcements from Overlabels',
            'tone' => 'neutral',
            'defaults' => [self::IN_APP => true, self::DISCORD => false],
            'locked' => [],
            'details' => [],
        ],
        self::INSTALLABLE => [
            'label' => 'Installables (seasonal extras)',
            'tone' => 'neutral',
            'defaults' => [self::IN_APP => true, self::DISCORD => false],
            'locked' => [],
            'details' => [],
        ],
    ];

    public static function exists(string $kind): bool
    {
        return isset(self::KINDS[$kind]);
    }

    public static function defaultTone(string $kind): string
    {
        return self::KINDS[$kind]['tone'];
    }

    public static function isKept(string $kind): bool
    {
        return in_array($kind, self::KEPT, true);
    }

    public static function isLocked(string $kind, string $destination): bool
    {
        return in_array($destination, self::KINDS[$kind]['locked'] ?? [], true);
    }

    public static function defaultFor(string $kind, string $destination): bool
    {
        return self::KINDS[$kind]['defaults'][$destination] ?? false;
    }
}
