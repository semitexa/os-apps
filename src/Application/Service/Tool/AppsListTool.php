<?php

declare(strict_types=1);

namespace Semitexa\OsApps\Application\Service\Tool;

use Semitexa\Core\Attribute\InjectAsReadonly;
use Semitexa\Core\Tool\AsTool;
use Semitexa\Core\Tool\PartOfApp;
use Semitexa\Core\Tool\ToolArgumentPolicy;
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

/** The apps of the site as the Apps window lists them. */
#[PartOfApp(AppsApp::class)]
#[AsTool(
    name: 'apps_list',
    title: 'Apps of this site',
    summary: 'List the apps of this site, what the site says about each, and how many people and groups each is given to.',
    useWhen: 'The user asks which apps there are, which are on, off or restricted, or before giving an app to somebody.',
    avoidWhen: 'The user wants the window itself (the Apps app), or who holds one app (app_access_list).',
    readOnly: true,
    openWorld: false,
    confirmation: ToolConfirmation::Never,
    argumentPolicy: ToolArgumentPolicy::None,
    surfaces: ['web', 'mcp'],
)]
final class AppsListTool implements ToolInterface, OsSurfaceSkillInterface
{
    #[InjectAsReadonly]
    protected AppsVisit $visit;

    #[InjectAsReadonly]
    protected AppsView $view;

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
        $apps = $this->view->apps($keeper, $siteId, $words);
        $lines = array_map(static fn (array $app): string => sprintf('%s (%s): %s', $app['title'], $app['name'], $app['why'] ?? $app['state']['label']
            . ($app['people'] + $app['groups'] > 0 ? '; ' . $words->say('os-apps.held', ['people' => $app['people'], 'groups' => $app['groups']]) : '')), $apps);

        return ToolResult::text(implode("\n", $lines), ['apps' => array_map(static fn (array $app): array => [
            'name' => $app['name'], 'title' => $app['title'], 'managed' => $app['managed'],
            'state' => $app['managed'] ? ($app['state']['value'] ?: 'unset') : null, 'people' => $app['people'], 'groups' => $app['groups'],
        ], $apps)]);
    }
}
