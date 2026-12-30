<?php

declare(strict_types=1);

namespace Semitexa\OsApps\Application\Ui\Form;

use Semitexa\Core\Attribute\AsService;
use Semitexa\Core\Attribute\ExecutionScoped;
use Semitexa\Core\Attribute\InjectAsReadonly;
use Semitexa\OsApps\Application\Payload\Request\AppsPayload;
use Semitexa\OsApps\Application\Service\AppsChange;
use Semitexa\OsApps\Application\Service\AppsVisit;
use Semitexa\Os\Application\Service\OsWords;
use Semitexa\PlatformUi\Application\Service\Submit\UiFormFieldsInterface;
use Semitexa\PlatformUi\Application\Service\Submit\UiFormSubmitActionInterface;
use Semitexa\PlatformUi\Attribute\AsFormSubmitAction;
use Semitexa\PlatformUi\Domain\Model\Event\UiFormSubmitActionContext;
use Semitexa\PlatformUi\Domain\Model\Event\UiFormSubmitActionResult;
use Semitexa\PlatformUi\Domain\Model\Field\Field;

/** Makes a group; the owner may make it for every site. */
#[AsService]
#[ExecutionScoped]
#[AsFormSubmitAction(self::NAME)]
final class CreateGroupAction implements UiFormSubmitActionInterface, UiFormFieldsInterface
{
    public const string NAME = 'os-apps.group-create';

    #[InjectAsReadonly]
    protected AppsChange $change;

    #[InjectAsReadonly]
    protected AppsVisit $visit;

    public function name(): string
    {
        return self::NAME;
    }

    public function fields(): array
    {
        $words = OsWords::ofConsole();
        $fields = [Field::text('name')->label($words->say('os-apps.group-name'))->help($words->say('os-apps.group-name-help'))->required()->rule(['maxLength', 64])];
        // On the root site every group is one of every site, so there is nothing to choose.
        if ($this->visit->hasSites() && $this->visit->siteId() !== '' && $this->visit->keeper()?->owner === true) {
            $fields[] = Field::boolean('shared')->label($words->say('os-apps.group-shared'));
        }

        return $fields;
    }

    public function handle(UiFormSubmitActionContext $context): UiFormSubmitActionResult
    {
        return FormAnswer::of($this->change->createGroup(FormAnswer::value($context, 'name'), in_array(FormAnswer::value($context, 'shared'), ['1', 'true', 'on'], true)), AppsPayload::GROUP);
    }
}
