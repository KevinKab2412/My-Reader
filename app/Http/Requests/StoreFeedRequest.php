<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreFeedRequest extends FormRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'url' => ['required', 'string', 'max:2048', 'url:http,https'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'url.url' => 'Enter a full web address starting with http:// or https://.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $url = trim((string) $this->input('url'));

        if (preg_match('/^@[\w.-]+$/', $url)) {
            $url = 'https://www.youtube.com/'.$url;
        } elseif (preg_match('/^UC[A-Za-z0-9_-]{22}$/', $url)) {
            $url = 'https://www.youtube.com/channel/'.$url;
        } elseif ($url !== '' && ! preg_match('#^[a-z][a-z0-9+.-]*://#i', $url) && str_contains($url, '.')) {
            $url = 'https://'.$url;
        }

        $this->merge(['url' => $url]);
    }
}
