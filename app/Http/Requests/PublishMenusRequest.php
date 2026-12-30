<?php

namespace App\Http\Requests;

use App\Models\Site;
use App\Models\SiteMenu;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

final class PublishMenusRequest extends FormRequest
{
    public function rules(): array
    {
        $rules = ['revision' => ['required', 'integer', 'min:0']];
        foreach (['header', 'footer'] as $group) {
            $rules[$group] = ['present', 'array', 'list', 'max:'.SiteMenu::MAX_LINKS];
            $rules[$group.'.*'] = ['array:label,target,hidden,url'];
            $rules[$group.'.*.label'] = ['required', 'string', 'max:'.SiteMenu::MAX_LABEL];
            $rules[$group.'.*.target'] = ['required', 'string', 'max:190'];
            $rules[$group.'.*.hidden'] = ['sometimes', 'boolean'];
            $rules[$group.'.*.url'] = ['nullable', 'url:https', 'max:2048'];
        }

        return $rules;
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            foreach (['header', 'footer'] as $group) {
                foreach ($this->input($group) as $i => $entry) {
                    if ($entry['target'] !== 'external') {
                        continue;
                    }
                    $url = $entry['url'] ?? '';
                    $host = strtolower(rtrim(parse_url($url, PHP_URL_HOST) ?? '', '.'));
                    if (! filter_var($url, FILTER_VALIDATE_URL) || parse_url($url, PHP_URL_USER) !== null ||
                        in_array($host, [strtolower($this->getHost()), strtolower(Site::current()->primary_host ?? '')], true)) {
                        $validator->errors()->add("$group.$i.url", ucfirst($group).' link '.($i + 1).' needs an external HTTPS address. For this site, choose a destination from the list.');
                    }
                }
            }
        }];
    }
}
