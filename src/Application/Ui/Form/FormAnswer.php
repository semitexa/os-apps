<?php

declare(strict_types=1);

namespace Semitexa\OsApps\Application\Ui\Form;

use Semitexa\OsApps\Application\Payload\Request\AppsPayload;
use Semitexa\OsApps\Domain\Model\AppsAnswer;
use Semitexa\PlatformUi\Domain\Model\Event\UiFormSubmitActionContext;
use Semitexa\PlatformUi\Domain\Model\Event\UiFormSubmitActionResult;

/** What the forms of this package have in common: reading a form and saying what came of it. */
final class FormAnswer
{
    /**
     * The page of what was changed is drawn anew and tells the other windows (`changed`, js/apps.js); a refusal stays in the form.
     *
     * @param string $kind of what: {@see AppsPayload::GROUP}, or nothing for an app
     */
    public static function of(AppsAnswer $answer, string $kind = ''): UiFormSubmitActionResult
    {
        return $answer->done
            ? UiFormSubmitActionResult::accepted($answer->said)->redirectingTo('/os/app/apps?ref=' . $kind . rawurlencode($answer->id) . '&changed=1')
            : UiFormSubmitActionResult::rejected($answer->said);
    }

    /** A signed prop of the form: what the page was drawn for, never what the browser sent. */
    public static function prop(UiFormSubmitActionContext $context, string $name): string
    {
        $value = $context->props[$name] ?? null;

        return is_string($value) ? $value : '';
    }

    public static function value(UiFormSubmitActionContext $context, string $name): string
    {
        $value = $context->values[$name] ?? null;

        return is_scalar($value) ? trim((string) $value) : '';
    }
}
