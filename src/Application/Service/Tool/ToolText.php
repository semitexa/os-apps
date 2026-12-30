<?php

declare(strict_types=1);

namespace Semitexa\OsApps\Application\Service\Tool;

use Semitexa\Core\Tool\ToolResult;
use Semitexa\Os\Application\Service\OsSkillText;
use Semitexa\OsApps\Domain\Model\AppsAnswer;
use Semitexa\Platform\User\Application\Service\CurrentAppAccess;

/** What the tools of this package have in common: reading an argument and answering. */
final class ToolText
{
    /** @param array<string, mixed> $arguments */
    public static function argument(array $arguments, string $name): string
    {
        $value = $arguments[$name] ?? null;

        return is_scalar($value) ? trim((string) $value) : '';
    }

    /** The name of the app somebody called by its name or its title, in any case; what they said where there is none, so the refusal is the one a wrong name gets. */
    public static function app(string $said): string
    {
        $apps = CurrentAppAccess::catalog()->apps();
        if (isset($apps[$said])) {
            return $said;
        }
        $wanted = mb_strtolower($said);
        foreach ($apps as $name => ['app' => $app]) {
            if (in_array($wanted, [mb_strtolower($name), mb_strtolower($app->title), mb_strtolower(OsSkillText::titleOf($name, $app->title))], true)) {
                return $name;
            }
        }

        return $said;
    }

    public static function of(AppsAnswer $answer): ToolResult
    {
        return $answer->done ? ToolResult::text($answer->said) : ToolResult::error($answer->said);
    }
}
