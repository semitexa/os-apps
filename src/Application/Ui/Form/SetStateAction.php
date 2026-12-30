<?php

declare(strict_types=1);

namespace Semitexa\OsApps\Application\Ui\Form;

use Semitexa\Core\Attribute\AsService;
use Semitexa\Core\Attribute\ExecutionScoped;
use Semitexa\Core\Attribute\InjectAsReadonly;
use Semitexa\OsApps\Application\Service\AppsChange;
use Semitexa\OsApps\Application\Service\AppsView;
use Semitexa\Os\Application\Service\OsWords;
use Semitexa\PlatformUi\Application\Service\Submit\UiFormFieldsInterface;
use Semitexa\PlatformUi\Application\Service\Submit\UiFormSubmitActionInterface;
use Semitexa\PlatformUi\Attribute\AsFormSubmitAction;
use Semitexa\PlatformUi\Domain\Model\Event\UiFormSubmitActionContext;
use Semitexa\PlatformUi\Domain\Model\Event\UiFormSubmitActionResult;
use Semitexa\PlatformUi\Domain\Model\Field\Field;

/** What the site says about one app: the owner chooses, the change is asked of the store again. */
#[AsService]
#[ExecutionScoped]
#[AsFormSubmitAction(self::NAME)]
final class SetStateAction implements UiFormSubmitActionInterface, UiFormFieldsInterface
{
    public const string NAME = 'os-apps.state';

    #[InjectAsReadonly]
    protected AppsChange $change;

    /** The choice that takes the site's word back: a choice of a form is never empty. */
    public const string UNSAID = 'unsaid';

    public function name(): string
    {
        return self::NAME;
    }

    public function fields(): array
    {
        $words = OsWords::ofConsole();
        $options = [];
        foreach (array_keys(AppsView::STATES) as $state) {
            $options[$state === '' ? self::UNSAID : $state] = $words->say('os-apps.choose.' . ($state === '' ? 'default' : $state));
        }

        return [Field::choice('state', $options)->label($words->say('os-apps.who-opens'))->required()];
    }

    public function handle(UiFormSubmitActionContext $context): UiFormSubmitActionResult
    {
        $state = FormAnswer::value($context, 'state');

        return FormAnswer::of($this->change->setState(FormAnswer::prop($context, 'app'), $state === self::UNSAID ? '' : $state));
    }
}
