<?php

declare(strict_types=1);

use App\AI\ReplySchema;

/**
 * @param  array<string, mixed>  $node
 */
function assertStrictObjects(array $node): void
{
    if (($node['type'] ?? null) === 'object') {
        expect($node['additionalProperties'])->toBeFalse()
            ->and($node['required'])->toBe(array_keys($node['properties']));
    }

    foreach ($node as $child) {
        if (is_array($child)) {
            assertStrictObjects($child);
        }
    }
}

it('stays strict-mode compatible with offers and markets, and without them', function (array $schema) {
    assertStrictObjects($schema);

    expect($schema['required'])->toBe(['reply', 'action', 'handoff', 'offer', 'refs']);
})->with([
    'with offers and markets' => [ReplySchema::for(['halloween_party'], ['stream_highlights_pack_demo'], ['US', 'AU', 'PT'])],
    'nothing to propose' => [ReplySchema::for([])],
]);

it('lets the model name only listed offers and markets, always nullable', function () {
    $schema = ReplySchema::for(['amazon_storefront'], ['stream_highlights_pack_demo'], ['US', 'AU']);

    expect($schema['properties']['offer']['anyOf'][0])->toBe(['type' => 'null'])
        ->and($schema['properties']['offer']['anyOf'][1]['properties']['offer_id']['enum'])->toBe(['stream_highlights_pack_demo'])
        ->and($schema['properties']['action']['anyOf'][1]['properties']['market']['anyOf'][1]['enum'])->toBe(['US', 'AU']);
});

it('offers nothing to propose when the server lists no offer', function () {
    $schema = ReplySchema::for(['halloween_party']);

    expect($schema['properties']['offer'])->toBe(['type' => 'null'])
        ->and($schema['properties']['action']['anyOf'][1]['properties']['market'])->toBe(['type' => 'null']);
});
