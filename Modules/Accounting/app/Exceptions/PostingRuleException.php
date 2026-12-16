<?php

namespace Modules\Accounting\Exceptions;

use RuntimeException;

/**
 * Raised when a financial movement cannot be posted because the routing rule
 * that should drive it is missing, stopped, or not fully configured.
 *
 * The message is written for the accountant: it names the rule, says which
 * side is missing, and points to the screen that fixes it.
 */
class PostingRuleException extends RuntimeException
{
    protected string $ruleKey = '';

    public static function missing(string $ruleKey, string $title): self
    {
        $exception = new self(__('لا توجد قاعدة توجيه محاسبية لهذه العملية: «:title» (:key). أضفها من شاشة إعدادات التوجيه المحاسبي ثم أعد المحاولة.', [
            'title' => $title,
            'key' => $ruleKey,
        ]));
        $exception->ruleKey = $ruleKey;

        return $exception;
    }

    public static function inactive(string $ruleKey, string $title): self
    {
        $exception = new self(__('قاعدة التوجيه المحاسبية «:title» موقوفة، لذلك لا يمكن ترحيل العملية. فعّلها من شاشة إعدادات التوجيه المحاسبي ثم أعد المحاولة.', [
            'title' => $title,
        ]));
        $exception->ruleKey = $ruleKey;

        return $exception;
    }

    /**
     * @param string[] $missingParts
     */
    public static function incomplete(string $ruleKey, string $title, array $missingParts): self
    {
        $exception = new self(__('قاعدة التوجيه المحاسبية «:title» غير مكتملة: لم يُحدد :parts. حددها من شاشة إعدادات التوجيه المحاسبي ثم أعد المحاولة.', [
            'title' => $title,
            'parts' => implode(' و', $missingParts),
        ]));
        $exception->ruleKey = $ruleKey;

        return $exception;
    }

    public function ruleKey(): string
    {
        return $this->ruleKey;
    }
}
