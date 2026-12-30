<?php

declare(strict_types=1);

namespace Semitexa\OsApps\Application\Service\Tool;

use Semitexa\Core\Attribute\InjectAsReadonly;
use Semitexa\Core\Tool\AsTool;
use Semitexa\Core\Tool\PartOfApp;
use Semitexa\Core\Tool\ToolCall;
use Semitexa\Core\Tool\ToolConfirmation;
use Semitexa\Core\Tool\ToolInterface;
use Semitexa\Core\Tool\ToolResult;
use Semitexa\Os\Domain\Contract\OsSurfaceSkillInterface;
use Semitexa\OsApps\Application\Payload\Request\AppsPayload;
use Semitexa\OsApps\Application\Service\AppsApp;
use Semitexa\OsApps\Application\Service\AppsView;
use Semitexa\OsApps\Application\Service\AppsVisit;
use Semitexa\Os\Application\Service\OsWords;
use Semitexa\Platform\User\Application\Db\MySQL\Repository\PlatformUserRepository;
use Semitexa\Platform\User\Domain\Contract\PlatformUserRepositoryInterface;

/** Who holds one app, or what one person opens and why. */
#[PartOfApp(AppsApp::class)]
#[AsTool(
    name: 'app_access_list',
    title: 'Who opens an app',
    summary: 'Say who an app of this site is given to, or which apps one person opens here and why.',
    useWhen: 'The user asks who has access to an app, or what somebody can open and why.',
    avoidWhen: 'The user asks only which apps there are (apps_list).',
    readOnly: true,
    openWorld: false,
    confirmation: ToolConfirmation::Never,
    exposeArguments: ['app', 'email'],
    argumentHints: [
        'app' => 'The app: its name or its title, as apps_list says it. Give this or an email, not both.',
        'email' => 'The email of a person, to see what they open. Give this or an app, not both.',
    ],
    surfaces: ['web', 'mcp'],
)]
final class AppAccessListTool implements ToolInterface, OsSurfaceSkillInterface
{
    #[InjectAsReadonly]
    protected AppsVisit $visit;

    #[InjectAsReadonly]
    protected AppsView $view;

    #[InjectAsReadonly]
    protected PlatformUserRepositoryInterface $users;

    /** Whom the console does not open the window to, it does not offer the tool either. */
    public static function surface(): string
    {
        return AppsPayload::class;
    }

    public function call(array $arguments, ToolCall $call): ToolResult
    {
        $words = OsWords::ofConsole();
        $keeper = $this->visit->keeperOfOpenApp();
        $siteId = $this->visit->siteId();
        if ($keeper === null || $siteId === null) {
            return ToolResult::error($words->say('os-apps.said.not-yours'));
        }
        $app = ToolText::argument($arguments, 'app');
        $email = ToolText::argument($arguments, 'email');
        if (($app === '') === ($email === '')) {
            return ToolResult::error('Say one of the two: an app, or the email of a person.');
        }
        if ($app !== '') {
            $one = $this->view->app($keeper, $siteId, ToolText::app($app), $words);
            if ($one === null) {
                return ToolResult::error($words->say('os-apps.said.no-such-app'));
            }
            $lines = [$one['app']['title'] . ': ' . ($one['app']['why'] ?? $words->say('os-apps.choose.' . ($one['app']['state']['value'] ?: 'default')))];
            foreach ($one['holders'] as $holder) {
                $lines[] = '- ' . $holder['label'] . ($holder['note'] === null ? '' : ' (' . $holder['note'] . ')') . ', ' . $holder['since'];
            }

            return ToolResult::text(implode("\n", $lines));
        }
        $user = $this->users->findByEmail(PlatformUserRepository::normalizeEmail($email), $this->visit->hasSites() ? $siteId : null);
        $person = $user === null ? null : $this->view->person($keeper, $siteId, $user->getId(), $words);
        if ($person === null) {
            return ToolResult::error($words->say('os-apps.said.no-such-person', ['email' => $email]));
        }

        return ToolResult::text(implode("\n", array_map(
            static fn (array $row): string => sprintf('%s: %s. %s', $row['title'], $words->say($row['opens'] ? 'os-apps.opens' : 'os-apps.opens-not'), $row['why']),
            $person['apps'],
        )));
    }
}
