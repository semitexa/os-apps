<?php

declare(strict_types=1);

namespace Semitexa\OsApps\Domain\Model;

/** What came of a change that was asked for, said to the person who asked, in their language. */
final readonly class AppsAnswer
{
    /** @param string $id of what was made or changed, where there is one: the page to show next */
    private function __construct(public bool $done, public string $said, public string $id = '')
    {
    }

    public static function done(string $said, string $id = ''): self
    {
        return new self(true, $said, $id);
    }

    public static function refused(string $said): self
    {
        return new self(false, $said);
    }
}
