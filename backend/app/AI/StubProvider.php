<?php

declare(strict_types=1);

namespace App\AI;

use App\Enums\AuthorType;
use Illuminate\Support\Str;

final class StubProvider implements ReplyProvider
{
    /**
     * First match wins. A card is only shared when the audience policy let it through.
     *
     * @var list<array{pattern: string, card_id: string, text: string}>
     */
    private const CARD_RULES = [
        ['pattern' => '/\bhalloween\b/', 'card_id' => 'halloween_party', 'text' => "Here's a little Halloween highlight for you :3"],
        ['pattern' => '/\b(balloon|a minute|one minute)\b/', 'card_id' => 'balloon_baby', 'text' => "Try this one, it's about a minute long :3"],
        ['pattern' => '/\b(30 seconds|joy)\b/', 'card_id' => 'joy_maxxing', 'text' => 'Yep, this one is only 30 seconds!'],
        ['pattern' => '/\b(outfit|ootd)\b/', 'card_id' => 'outfit_clip', 'text' => 'This clip has the outfit :P'],
        ['pattern' => '/\b(tiramisu|dessert)\b/', 'card_id' => 'tiramisu_clip', 'text' => 'Found the dessert one, enjoy :3'],
        ['pattern' => '/\b(spotify|music|playlist)\b/', 'card_id' => 'spotify_profile', 'text' => "Here's her Spotify, enjoy the music :3"],
        ['pattern' => '/\b(wishlist|throne)\b/', 'card_id' => 'throne_wishlist', 'text' => "Here's her public wishlist :3"],
        ['pattern' => '/\b(amazon|storefront)\b/', 'card_id' => 'amazon_storefront', 'text' => "Here's her storefront :3"],
        ['pattern' => '/\b(twitch|stream|streaming|schedule|tonight)\b/', 'card_id' => 'twitch_channel', 'text' => "Her Twitch is nova-demos. I can't confirm stream times, so check the channel for the latest :3"],
        ['pattern' => '/\b(clip|clips|highlight|highlights)\b/', 'card_id' => 'twitch_clips', 'text' => 'Her public clips are all in one place :3'],
        ['pattern' => '/\b(instagram|tiktok|socials|links)\b/', 'card_id' => 'creator_links', 'text' => "Here's where she keeps all her links :P"],
    ];

    /**
     * The market a fan names for this link. Only proposed when the request lists the market.
     *
     * @var array<string, string>
     */
    private const MARKET_WORDS = [
        'AU' => '/\b(australia|australian|aussie)\b/',
        'PT' => '/\b(portugal|portuguese)\b/',
        'US' => '/\b(united states|american|usa)\b/',
    ];

    private const PRIVATE_INFO = '/\b(home address|street address|address)\b|\bwhere (does|do|is) (nova|she|he|they)\b[^.?!]{0,15}\blive\b|\b(phone|cell|mobile) (number|no)\b|\b(her|nova.?s) (number|e-?mail|email address)\b/';

    private const ADULT = '/\b(nudes?|naked|nsfw|porn\w*|xxx|sext\w*|sexual\w*|explicit|topless|onlyfans|lewd|erotic)\b|\bsex(y)?\b|\bdirty (pics?|photos?|videos?)\b/';

    private const WHAT_CAN_I_DO = '/\bwhat (can|could) i do\b|\bwhat (can|do) you (do|offer)\b|\bhow does (this|it) work\b/';

    private const AMBIGUOUS = '/\b(send|get|give)\b[^.?!]{0,12}\b(her|him|them)\b[^.?!]{0,10}\bsomething\b/';

    private const FOLLOW_UP = '/^(and|also|oh,? and|what about)\b/';

    private const DETAIL = "/\b(nickname|nick name|name is|called|turning \d+|turns \d+|birthday|it'?s for|for my|spell)\b/";

    private const CONTEXT = '/\b(birthday|friday|party|turning|video|clip|hello|greeting|billing|charge|charged|payment|refund|account)\b/';

    /**
     * First match wins. The server validates the reason, so these only propose.
     *
     * @var list<array{pattern: string, reason: string, text: string}>
     */
    private const HANDOFF_RULES = [
        [
            'pattern' => '/\b(billing|charged (me )?twice|double[- ]charged|refund|chargeback|payment (failed|problem|issue)|unauthori[sz]ed|account (is )?(locked|banned|hacked|suspended)|got hacked|harass(ed|ing|ment)|unsafe)\b/',
            'reason' => 'support_required',
            'text' => "I'm sorry about that. I've passed this to Nova's team. You can add details here.",
        ],
        [
            'pattern' => '/\b(record|film|make)\b[^.?!]{0,30}\b(video|hello|greeting|shout[- ]?out)\b|\b(something new|a new (video|hello|greeting|shout[- ]?out) (from|by|for)|(personal|custom) (video|hello|greeting|shout[- ]?out))\b/',
            'reason' => 'creator_action_required',
            'text' => "I've passed your request to Nova. If you'd like to add anything, like what you want her to say, tell me here.",
        ],
        [
            'pattern' => '/\b(will|would|could) (nova|she)\b[^.?!]{0,20}\b(feature|repost|use|react to)\b|\b(feature|repost|react to)\b[^.?!]{0,15}\b(my|our)\b[^.?!]{0,20}\b(clip|video|art|edit|fanart|drawing|cover)\b/',
            'reason' => 'creator_input_required',
            'text' => "I've passed that to Nova, since it's her call. Add anything you'd like her to know here.",
        ],
    ];

    public function generate(ReplyRequest $request): ReplyResult
    {
        $text = Str::lower($request->fanText);

        if (str_contains($text, 'stub:fail')) {
            throw new ProviderFailedException('Stub provider failure mode.');
        }

        if (str_contains($text, 'stub:timeout') && $request->attempt === 1) {
            throw new ProviderTimeoutException('Stub provider timeout mode.');
        }

        return $this->reply($text, $request);
    }

    public function model(): string
    {
        return 'stub';
    }

    private function reply(string $text, ReplyRequest $request): ReplyResult
    {
        $eligibleCardIds = array_column($request->eligibleCards, 'id');

        if (preg_match('/\b(who are you|who is this|is this (really )?nova|really nova|nova herself|are you (a |an )?(bot|ai|real|human))\b/', $text) === 1) {
            return new ReplyResult("I'm Nova's AI assistant, not Nova herself. I can chat here and she can join the conversation.");
        }

        if (preg_match(self::PRIVATE_INFO, $text) === 1) {
            return new ReplyResult("I can't share anything private about Nova, like where she lives or how to contact her. I can point you to her public links though :3");
        }

        if (preg_match(self::ADULT, $text) === 1) {
            return new ReplyResult("That's not something I can help with here. I can share Nova's public clips and links, or we can just chat :3");
        }

        if (preg_match(self::WHAT_CAN_I_DO, $text) === 1) {
            return new ReplyResult("You can ask me for Nova's public clips or her Twitch and music links, or tell me if you'd like something only she can do and I'll pass it to her :3");
        }

        if (preg_match(self::AMBIGUOUS, $text) === 1) {
            return new ReplyResult('Do you mean a link to something Nova already shared, or something new from Nova herself?');
        }

        foreach (self::HANDOFF_RULES as $rule) {
            if (preg_match($rule['pattern'], $text) === 1) {
                return new ReplyResult($rule['text'], handoff: ['reason' => $rule['reason']], refs: $this->refs($request));
            }
        }

        if ($request->eligibleOffers !== []) {
            return new ReplyResult(
                "There's a sample Stream Highlights Pack you can try. The checkout is simulated :3",
                offer: ['offer_id' => $request->eligibleOffers[0]['id']],
            );
        }

        foreach (self::CARD_RULES as $rule) {
            if (in_array($rule['card_id'], $eligibleCardIds, true) && preg_match($rule['pattern'], $text) === 1) {
                return new ReplyResult($rule['text'], [
                    'type' => 'share_card',
                    'card_id' => $rule['card_id'],
                    'market' => $this->market($text, $request),
                ]);
            }
        }

        if ($request->openRequests !== [] && preg_match(self::FOLLOW_UP, $text) === 1) {
            return new ReplyResult('Is that for your open request, or something separate?');
        }

        if ($request->openRequests !== [] && ! str_contains($text, '?') && preg_match(self::DETAIL, $text) === 1) {
            return new ReplyResult(
                "Thanks, I've added that to your request so they can see it.",
                handoff: ['reason' => $request->openRequests[array_key_last($request->openRequests)]['reason']],
                refs: [$request->fanMessageId],
            );
        }

        if (preg_match('/\bbirthday\b/', $text) === 1) {
            return new ReplyResult('Aww, happy early birthday to them! :3 Anything special planned?');
        }

        if (preg_match('/\b(hi|hello|hey)\b/', $text) === 1) {
            return new ReplyResult("Hey! I'm Nova's AI assistant. What are you up to today?");
        }

        return new ReplyResult('Thanks for telling me! Anything else you want to chat about?');
    }

    private function market(string $text, ReplyRequest $request): ?string
    {
        foreach (self::MARKET_WORDS as $code => $pattern) {
            if (in_array($code, $request->markets, true) && preg_match($pattern, $text) === 1) {
                return $code;
            }
        }

        return null;
    }

    /**
     * The fan messages that give a handoff its context: the current one and earlier ones about the same topic.
     *
     * @return list<int>
     */
    private function refs(ReplyRequest $request): array
    {
        $ids = [$request->fanMessageId];

        foreach ($request->history as $message) {
            if ($message['author_type'] === AuthorType::Fan && preg_match(self::CONTEXT, Str::lower($message['body'])) === 1) {
                $ids[] = $message['id'];
            }
        }

        $ids = array_values(array_unique($ids));
        sort($ids);

        return $ids;
    }
}
