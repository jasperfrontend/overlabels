<?php

namespace App\Notifications;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * The normalized notification: a small core every destination can render, plus
 * a `details` block checked against its kind's schema in NotificationKinds.
 * Drivers render THIS, never a per-class toX(), so a new kind is data and a new
 * driver works for every kind at once.
 *
 * The recipient is the notifiable it is sent to and the time is the row's
 * created_at, so neither is carried here.
 */
final readonly class NotificationPayload
{
    public const int TITLE_MAX = 160;

    /**
     * @param  array<string, mixed>  $details
     */
    private function __construct(
        public string $kind,
        public string $title,
        public ?string $body,
        public ?string $link,
        public string $tone,
        public array $details,
    ) {}

    /**
     * @param  array<string, mixed>  $details
     *
     * @throws ValidationException when the payload does not match its kind
     */
    public static function make(
        string $kind,
        string $title,
        ?string $body = null,
        ?string $link = null,
        ?string $tone = null,
        array $details = [],
    ): self {
        $data = compact('kind', 'title', 'body', 'link', 'tone', 'details');

        Validator::make($data, [
            'kind' => ['required', 'string', 'in:'.implode(',', array_keys(NotificationKinds::KINDS))],
            'title' => ['required', 'string', 'max:'.self::TITLE_MAX],
            'body' => ['nullable', 'string', 'max:2000'],
            // An internal path only: a notification never sends anyone off site.
            'link' => ['nullable', 'string', 'max:500', 'regex:#^/(?![/\\\\])#'],
            'tone' => ['nullable', 'string', 'in:'.implode(',', NotificationKinds::TONES)],
            'details' => ['array'],
        ])->validate();

        $tone ??= NotificationKinds::defaultTone($kind);
        $kept = NotificationKinds::isKept($kind);

        if (($tone === 'removal') !== $kept) {
            throw ValidationException::withMessages([
                'tone' => $kept
                    ? 'A removal or ban notice is always red.'
                    : 'Red is kept for removal and ban notices.',
            ]);
        }

        $schema = NotificationKinds::KINDS[$kind]['details'];
        $unknown = array_diff(array_keys($details), array_keys($schema));

        if ($unknown !== []) {
            throw ValidationException::withMessages([
                'details' => 'Not part of a '.$kind.': '.implode(', ', $unknown).'.',
            ]);
        }

        Validator::make($details, $schema)->validate();

        return new self($kind, $title, $body, $link, $tone, $details);
    }

    /**
     * Rebuild from a stored row, without validating again: a schema that grows
     * a field later must not make old rows unreadable.
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromStored(string $kind, array $data): self
    {
        return new self(
            $kind,
            (string) ($data['title'] ?? ''),
            $data['body'] ?? null,
            $data['link'] ?? null,
            (string) ($data['tone'] ?? NotificationKinds::defaultTone($kind)),
            (array) ($data['details'] ?? []),
        );
    }

    /**
     * What the database copy stores in `data`. The kind has its own column.
     *
     * @return array{title: string, body: ?string, link: ?string, tone: string, details: array<string, mixed>}
     */
    public function toArray(): array
    {
        return [
            'title' => $this->title,
            'body' => $this->body,
            'link' => $this->link,
            'tone' => $this->tone,
            'details' => $this->details,
        ];
    }
}
