<?php

namespace Modules\Nursery\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StorePackageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('nursery.packages.create') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'nursery_id' => ['required', 'integer', 'exists:nurseries,id'],
            'title_en'   => ['required', 'string', 'max:191'],
            'title_ar'   => ['required', 'string', 'max:191'],
            'body_en'    => ['nullable', 'string'],
            'body_ar'    => ['nullable', 'string'],
            'price'      => ['required', 'numeric', 'min:0'],
            'discount'   => ['nullable', 'numeric', 'min:0'],
            'sort'       => ['nullable', 'integer', 'min:0'],
            'status'     => ['required', 'in:0,1,active,inactive'],
            'features'   => ['nullable', 'array'],
            'features.*' => ['nullable', 'string', 'max:255'],
            'videos'     => ['nullable', 'array'],
            'videos.*'   => ['nullable', 'string', 'max:500'],
            'image'      => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'images'     => ['nullable', 'array'],
            'images.*'   => ['image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'remove_image'     => ['nullable', 'boolean'],
            'keep_images'      => ['nullable', 'array'],
            'keep_images.*'    => ['string'],
        ];
    }
}
