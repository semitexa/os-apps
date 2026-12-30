<?php

declare(strict_types=1);

namespace Semitexa\OsApps\Application\Ui\Form;

use Semitexa\Core\Attribute\AsService;
use Semitexa\Core\Attribute\ExecutionScoped;
use Semitexa\Core\Attribute\InjectAsReadonly;
use Semitexa\OsApps\Application\Payload\Request\AppsPayload;
use Semitexa\OsApps\Application\Service\AppsChange;
use Semitexa\Os\Application\Service\OsWords;
use Semitexa\PlatformUi\Application\Service\Submit\UiFormFieldsInterface;
use Semitexa\PlatformUi\Application\Service\Submit\UiFormSubmitActionInterface;
use Semitexa\PlatformUi\Attribute\AsFormSubmitAction;
use Semitexa\PlatformUi\Domain\Model\Event\UiFormSubmitActionContext;
use Semitexa\PlatformUi\Domain\Model\Event\UiFormSubmitActionResult;
use Semitexa\PlatformUi\Domain\Model\Field\Field;

/** Gives the group of the page another name. */
#[AsService]
#[ExecutionScoped]
#[AsFormSubmitAction(self::NAME)]
final class RenameGroupAction implements UiFormSubmitActionInterface, UiFormFieldsInterface
{
    public const string NAME = 'os-apps.group-rename';

    #[InjectAsReadonly]
    protected AppsChange $change;

    public function name(): string
    {
        return self::NAME;
    }

    public function fields(): array
    {
        $words = OsWords::ofConsole();

        return [Field::text('name')->label($words->say('os-apps.group-name'))->help($words->say('os-apps.group-name-help'))->required()->rule(['maxLength', 64])];
    }

    public function handle(UiFormSubmitActionContext $context): UiFormSubmitActionResult
    {
        return FormAnswer::of($this->change->renameGroup(FormAnswer::prop($context, 'group'), FormAnswer::value($context, 'name')), AppsPayload::GROUP);
    }
}
