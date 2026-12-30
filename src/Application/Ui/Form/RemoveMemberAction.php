<?php

declare(strict_types=1);

namespace Semitexa\OsApps\Application\Ui\Form;

use Semitexa\Core\Attribute\AsService;
use Semitexa\Core\Attribute\ExecutionScoped;
use Semitexa\Core\Attribute\InjectAsReadonly;
use Semitexa\OsApps\Application\Payload\Request\AppsPayload;
use Semitexa\OsApps\Application\Service\AppsChange;
use Semitexa\PlatformUi\Application\Service\Submit\UiFormSubmitActionInterface;
use Semitexa\PlatformUi\Attribute\AsFormSubmitAction;
use Semitexa\PlatformUi\Domain\Model\Event\UiFormSubmitActionContext;
use Semitexa\PlatformUi\Domain\Model\Event\UiFormSubmitActionResult;

/** Takes the person of the row out of the group of the page. */
#[AsService]
#[ExecutionScoped]
#[AsFormSubmitAction(self::NAME)]
final class RemoveMemberAction implements UiFormSubmitActionInterface
{
    public const string NAME = 'os-apps.member-remove';

    #[InjectAsReadonly]
    protected AppsChange $change;

    public function name(): string
    {
        return self::NAME;
    }

    public function handle(UiFormSubmitActionContext $context): UiFormSubmitActionResult
    {
        return FormAnswer::of($this->change->removeMember(FormAnswer::prop($context, 'group'), FormAnswer::prop($context, 'member')), AppsPayload::GROUP);
    }
}
