<?php

declare(strict_types=1);

namespace Semitexa\OsApps\Application\Ui\Form;

use Semitexa\Core\Attribute\AsService;
use Semitexa\Core\Attribute\ExecutionScoped;
use Semitexa\Core\Attribute\InjectAsReadonly;
use Semitexa\OsApps\Application\Service\AppsChange;
use Semitexa\OsApps\Application\Service\AppsVisit;
use Semitexa\Os\Application\Service\OsWords;
use Semitexa\PlatformUi\Application\Service\Submit\UiFormFieldsInterface;
use Semitexa\PlatformUi\Application\Service\Submit\UiFormSubmitActionInterface;
use Semitexa\PlatformUi\Attribute\AsFormSubmitAction;
use Semitexa\PlatformUi\Domain\Model\Event\UiFormSubmitActionContext;
use Semitexa\PlatformUi\Domain\Model\Event\UiFormSubmitActionResult;
use Semitexa\PlatformUi\Domain\Model\Field\Field;
use Semitexa\Platform\User\Application\Service\AppGroups;

/** Gives the app of the page to a group the visitor keeps. */
#[AsService]
#[ExecutionScoped]
#[AsFormSubmitAction(self::NAME)]
final class GrantToGroupAction implements UiFormSubmitActionInterface, UiFormFieldsInterface
{
    public const string NAME = 'os-apps.grant-group';

    #[InjectAsReadonly]
    protected AppsChange $change;

    #[InjectAsReadonly]
    protected AppsVisit $visit;

    #[InjectAsReadonly]
    protected AppGroups $groups;

    public function name(): string
    {
        return self::NAME;
    }

    public function fields(): array
    {
        $words = OsWords::ofConsole();
        $keeper = $this->visit->keeper();
        $siteId = $this->visit->siteId();

        return [
            Field::choice('group', $keeper === null || $siteId === null ? [] : array_column($this->groups->all($keeper, $siteId), 'name', 'id'))
                ->label($words->say('os-apps.group'))->required(),
        ];
    }

    public function handle(UiFormSubmitActionContext $context): UiFormSubmitActionResult
    {
        return FormAnswer::of($this->change->grantToGroup(FormAnswer::prop($context, 'app'), FormAnswer::value($context, 'group')));
    }
}
