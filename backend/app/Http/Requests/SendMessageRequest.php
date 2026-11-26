<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Conversation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SendMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $conversation = $this->route('conversation');

        if ($user === null || ! $conversation instanceof Conversation) {
            return false;
        }

        return $user->can($user->isFan() ? 'send' : 'reply', $conversation);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:2000'],
            'client_request_id' => [Rule::requiredIf(fn (): bool => $this->user()?->isFan() === true), 'uuid'],
        ];
    }
}
