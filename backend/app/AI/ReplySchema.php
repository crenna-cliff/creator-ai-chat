<?php

declare(strict_types=1);

namespace App\AI;

use App\Enums\HandoffReason;

final class ReplySchema
{
    /**
     * @param  list<string>  $cardIds
     * @param  list<string>  $offerIds  offers the server would accept right now
     * @param  list<string>  $markets  shopping countries a fan may ask for
     * @return array<string, mixed>
     */
    public static function for(array $cardIds, array $offerIds = [], array $markets = []): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['reply', 'action', 'handoff', 'offer', 'refs'],
            'properties' => [
                'reply' => ['type' => 'string'],
                'action' => $cardIds === [] ? ['type' => 'null'] : [
                    'anyOf' => [
                        ['type' => 'null'],
                        [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['type', 'card_id', 'market'],
                            'properties' => [
                                'type' => ['type' => 'string', 'enum' => ['share_card']],
                                'card_id' => ['type' => 'string', 'enum' => $cardIds],
                                'market' => $markets === [] ? ['type' => 'null'] : [
                                    'anyOf' => [['type' => 'null'], ['type' => 'string', 'enum' => $markets]],
                                ],
                            ],
                        ],
                    ],
                ],
                'handoff' => [
                    'anyOf' => [
                        ['type' => 'null'],
                        [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['reason'],
                            'properties' => [
                                'reason' => ['type' => 'string', 'enum' => array_column(HandoffReason::cases(), 'value')],
                            ],
                        ],
                    ],
                ],
                'offer' => $offerIds === [] ? ['type' => 'null'] : [
                    'anyOf' => [
                        ['type' => 'null'],
                        [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['offer_id'],
                            'properties' => [
                                'offer_id' => ['type' => 'string', 'enum' => $offerIds],
                            ],
                        ],
                    ],
                ],
                'refs' => ['type' => 'array', 'items' => ['type' => 'integer']],
            ],
        ];
    }
}
