<?php

declare(strict_types=1);

namespace Semitexa\OsApps\Application\Ui\Form;

use Semitexa\Core\Attribute\AsService;
use Semitexa\Core\Attribute\ExecutionScoped;
use Semitexa\Core\Attribute\InjectAsReadonly;
use Semitexa\OsApps\Application\Service\AppsChange;
use Semitexa\Os\Application\Service\OsWords;
use Semitexa\PlatformUi\Application\Service\Submit\UiFormFieldsInterface;
use Semitexa\PlatformUi\Application\Service\Submit\UiFormSubmitActionInterface;
use Semitexa\PlatformUi\Attribute\AsFormSubmitAction;
use Semitexa\PlatformUi\Domain\Model\Event\UiFormSubmitActionContext;
use Semitexa\PlatformUi\Domain\Model\Event\UiFormSubmitActionResult;
use Semitexa\PlatformUi\Domain\Model\Field\Field;

/** Gives the app of the page to an account of the site, named by its address. */
#[AsService]
#[ExecutionScoped]
#[AsFormSubmitAction(self::NAME)]
final class GrantToPersonAction implements UiFormSubmitActionInterface, UiFormFieldsInterface
{
    public const string NAME = 'os-apps.grant-person';

    #[InjectAsReadonly]
    protected AppsChange $change;

    public function name(): string
    {
        return self::NAME;
    }

    public function fields(): array
    {
        $words = OsWords::ofConsole();

        return [Field::email('email')->label($words->say('os-apps.person-email'))->required()->rule(['maxLength', 255])];
    }

    public function handle(UiFormSubmitActionContext $context): UiFormSubmitActionResult
    {
        return FormAnswer::of($this->change->grantToPerson(FormAnswer::prop($context, 'app'), FormAnswer::value($context, 'email')));
    }
}
