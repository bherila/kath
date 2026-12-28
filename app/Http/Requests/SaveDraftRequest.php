<?php

namespace App\Http\Requests;

use App\Blocks\BlockHtml;
use App\Blocks\BlockTree;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use InvalidArgumentException;

class SaveDraftRequest extends FormRequest
{
    private const MAX_LENGTH = 1_000_000;

    /** @var list<array{type: string, props: array<string, mixed>}> */
    private array $blocks = [];

    /** @return array<string, list<ValidationRule|string>> */
    public function rules(): array
    {
        return [
            'blocks' => ['present', 'array', 'max:300'],
            'html' => ['present', 'nullable', 'string', 'max:'.self::MAX_LENGTH],
            'revision' => ['required', 'integer', 'min:0'],
        ];
    }

    /** @return list<Closure(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            try {
                $this->blocks = BlockTree::clean($this->input('blocks'));
            } catch (InvalidArgumentException $exception) {
                $validator->errors()->add('blocks', $exception->getMessage());

                return;
            }
            if (strlen((string) json_encode($this->blocks)) > self::MAX_LENGTH) {
                $validator->errors()->add('blocks', 'This post is too long to save.');
            }
        }];
    }

    /** @return list<array{type: string, props: array<string, mixed>}> */
    public function blocks(): array
    {
        return $this->blocks;
    }

    public function html(): string
    {
        return $this->blocks === [] ? '' : BlockHtml::clean((string) $this->input('html'));
    }
}
