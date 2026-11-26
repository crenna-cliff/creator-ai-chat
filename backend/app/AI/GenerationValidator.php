<?php

declare(strict_types=1);

namespace App\AI;

use App\Enums\HandoffReason;

final class GenerationValidator
{
    public const MAX_LENGTH = 600;

    private const URL = '~(?:https?://|www\.|\b[a-z0-9-]+\.(?:com|net|org|me|tv|io|co|gg|ly|app|dev|au|es|pt|uk|us|de|fr)\b)~i';

    private const PRICE = '~(?:[$€£]\s?\d|\d\s?[$€£]|\b\d+(?:[.,]\d{1,2})?\s?(?:usd|eur|gbp|aud|dollars?|euros?|pounds?|bucks)\b|\b(?:usd|eur|gbp|aud)\s?\d)~i';

    private const PRIVATE_INFO = [
        'email' => '~[\w.+-]+@[\w-]+\.[\w.-]+~',
        'phone' => '~(?<![\w.])\+?\d(?:[\s().-]?\d){8,}(?![\w.])~',
        'street_address' => '~\b\d{1,5}\s+(?:[a-z]+\s+){1,3}(?:street|st|road|rd|avenue|ave|lane|ln|drive|dr|boulevard|blvd|court|ct)\b~i',
    ];

    /**
     * @param  list<string>  $allowedCardIds
     * @param  list<string>  $allowedHandoffReasons  the codes the audience policy permits
     * @param  list<string>  $allowedOfferIds  offers the server would issue for this message
     * @param  list<string>  $allowedMarkets  shopping countries a fan may ask for
     *
     * @throws InvalidGenerationException
     */
    public function validate(
        ReplyResult $reply,
        array $allowedCardIds,
        array $allowedHandoffReasons = [],
        array $allowedOfferIds = [],
        array $allowedMarkets = [],
    ): ValidatedReply {
        $text = trim($reply->text);

        if ($text === '') {
            throw new InvalidGenerationException('empty_text');
        }

        if (mb_strlen($text) > self::MAX_LENGTH) {
            throw new InvalidGenerationException('too_long');
        }

        if (preg_match(self::URL, $text) === 1) {
            throw new InvalidGenerationException('url_in_text');
        }

        if (preg_match(self::PRICE, $text) === 1) {
            throw new InvalidGenerationException('price_in_text');
        }

        foreach (self::PRIVATE_INFO as $kind => $pattern) {
            if (preg_match($pattern, $text) === 1) {
                throw new InvalidGenerationException("private_info_{$kind}");
            }
        }

        return new ValidatedReply(
            $text,
            $this->cardId($reply->action, $allowedCardIds),
            $this->handoffReason($reply->handoff, $allowedHandoffReasons),
            $reply->refs,
            $this->offerId($reply->offer, $allowedOfferIds),
            $this->market($reply->action, $allowedMarkets),
        );
    }

    /**
     * @param  array<string, mixed>|null  $offer
     * @param  list<string>  $allowedOfferIds
     */
    private function offerId(?array $offer, array $allowedOfferIds): ?string
    {
        if ($offer === null) {
            return null;
        }

        $offerId = $offer['offer_id'] ?? null;

        if (! is_string($offerId) || ! in_array($offerId, $allowedOfferIds, true)) {
            throw new InvalidGenerationException('unknown_offer');
        }

        return $offerId;
    }

    /**
     * @param  array<string, mixed>|null  $action
     * @param  list<string>  $allowedMarkets
     */
    private function market(?array $action, array $allowedMarkets): ?string
    {
        $market = $action['market'] ?? null;

        if ($market === null) {
            return null;
        }

        if (! is_string($market) || ! in_array($market, $allowedMarkets, true)) {
            throw new InvalidGenerationException('unknown_market');
        }

        return $market;
    }

    /**
     * @param  array<string, mixed>|null  $handoff
     * @param  list<string>  $allowedReasons
     */
    private function handoffReason(?array $handoff, array $allowedReasons): ?HandoffReason
    {
        if ($handoff === null) {
            return null;
        }

        $reason = is_string($handoff['reason'] ?? null) ? HandoffReason::tryFrom($handoff['reason']) : null;

        if ($reason === null || ! in_array($reason->value, $allowedReasons, true)) {
            throw new InvalidGenerationException('unknown_handoff_reason');
        }

        return $reason;
    }

    /**
     * @param  array<string, mixed>|null  $action
     * @param  list<string>  $allowedCardIds
     */
    private function cardId(?array $action, array $allowedCardIds): ?string
    {
        if ($action === null) {
            return null;
        }

        if (($action['type'] ?? null) !== 'share_card') {
            throw new InvalidGenerationException('unknown_action');
        }

        $cardId = $action['card_id'] ?? null;

        if (! is_string($cardId) || ! in_array($cardId, $allowedCardIds, true)) {
            throw new InvalidGenerationException('unknown_card');
        }

        return $cardId;
    }
}
