<?php

namespace Sunlit\Foundation\Feedback;

use Sunlit\Foundation\Feedback\Models\Message;

/**
 * Words for the timeline events on a ticket ("Sam set the status to Fixed"). The person sees only what
 * concerns them: status changes and merges. The team sees everything.
 */
final class Timeline
{
    /** Events a person is shown. */
    public const PUBLIC = ['status', 'merged', 'absorbed'];

    public static function visibleToPerson(Message $event): bool
    {
        return in_array($event->data['event'] ?? '', self::PUBLIC, true);
    }

    public static function describe(Message $event): string
    {
        $feedback = app(Feedback::class);
        $data = (array) $event->data;
        $who = $event->author?->name ?: __('The team');

        return match ($data['event'] ?? '') {
            'status' => ($data['note'] ?? null) === 'auto'
                ? __('Closed automatically after a quiet spell.')
                : __(':who set the status to :status.', ['who' => $who, 'status' => $feedback->statusLabel((string) ($data['to'] ?? ''))]),
            'assigned' => ($data['to'] ?? null) === null
                ? __(':who unassigned this.', ['who' => $who])
                : __(':who gave this to :to.', ['who' => $who, 'to' => $data['to']]),
            'changed' => self::changed($who, $data),
            'merged' => __('Folded into #:number, which already covers it.', ['number' => $data['into'] ?? '?']),
            'absorbed' => __('#:number was folded into this.', ['number' => $data['from'] ?? '?']),
            default => __('Updated.'),
        };
    }

    /** @param array<string, mixed> $data */
    private static function changed(string $who, array $data): string
    {
        $feedback = app(Feedback::class);
        $field = (string) ($data['field'] ?? '');
        $to = $data['to'] ?? null;

        return match ($field) {
            'priority' => __(':who set the priority to :to.', ['who' => $who, 'to' => $feedback->priorityLabel((string) $to)]),
            'type' => __(':who changed this to a :type.', ['who' => $who, 'type' => strtolower($feedback->typeLabel((string) $to))]),
            'is_public' => $to ? __(':who put this on the ideas board.', ['who' => $who]) : __(':who took this off the ideas board.', ['who' => $who]),
            'tags' => __(':who changed the tags to :tags.', ['who' => $who, 'tags' => is_array($to) && $to !== [] ? implode(', ', $to) : __('none')]),
            'category' => __(':who set the topic to :to.', ['who' => $who, 'to' => $to ?: __('none')]),
            default => __(':who made a change.', ['who' => $who]),
        };
    }
}
