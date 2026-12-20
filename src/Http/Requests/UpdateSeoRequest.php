<?php

namespace Bubmap\Seo\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The override a panel may write.
 *
 * Every field is optional and an absent field is left as it is; sending an
 * empty value is how the panel asks for the derived one back. The controller
 * gates the request on the configured permission.
 */
class UpdateSeoRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'title' => [
                'nullable',
                'string',
                'max:70',
            ],
            'description' => [
                'nullable',
                'string',
                'max:320',
            ],
            'canonical_url' => [
                'nullable',
                'string',
                'url',
                'max:255',
            ],
            'og_title' => [
                'nullable',
                'string',
                'max:70',
            ],
            'og_description' => [
                'nullable',
                'string',
                'max:320',
            ],
            // The comma belongs to the value, so the whole string is matched
            // against the configured set instead of using `in:`.
            'robots' => [
                'nullable',
                'string',
                Rule::in((array) config('seo.robots')),
            ],
            // The social card upload travels beside the text, because an
            // editor saving a page edits both at once. A replacement is what
            // the single-file collection keeps, so no separate delete field
            // is needed for it.
            'og_image' => [
                'nullable',
                'image',
                'mimes:jpeg,jpg,png,webp',
                'max:5120',
            ],
            'remove_og_image' => [
                'sometimes',
                'boolean',
            ],
        ];
    }
}
