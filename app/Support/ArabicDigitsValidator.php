<?php

namespace App\Support;

use Illuminate\Validation\Validator;

/**
 * Messages that come from lang/ar/validation.php show their numbers as Arabic-Indic digits (٣ not 3).
 * Messages written inline in a Request are left alone, and so are the input and the API data: only the message text changes.
 */
class ArabicDigitsValidator extends Validator
{
    public function makeReplacements($message, $attribute, $rule, $parameters)
    {
        $message = parent::makeReplacements($message, $attribute, $rule, $parameters);

        if ($this->translator->getLocale() !== 'ar' || $this->getInlineMessage($this->replacePlaceholderInString($attribute), $rule) !== null) {
            return $message;
        }

        return strtr($message, ['0' => '٠', '1' => '١', '2' => '٢', '3' => '٣', '4' => '٤', '5' => '٥', '6' => '٦', '7' => '٧', '8' => '٨', '9' => '٩']);
    }
}
