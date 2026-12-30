<?php

declare(strict_types=1);

namespace Semitexa\OsApps\Application\Handler\PayloadHandler;

use Semitexa\Core\Attribute\AsPayloadHandler;
use Semitexa\Core\Attribute\InjectAsReadonly;
use Semitexa\Core\Contract\TypedHandlerInterface;
use Semitexa\Core\Tool\AppAccessSubject;
use Semitexa\Os\Application\Service\OsWords;
use Semitexa\OsApps\Application\Payload\Request\AppsPayload;
use Semitexa\OsApps\Application\Resource\Response\AppsResource;
use Semitexa\OsApps\Application\Service\AppsView;
use Semitexa\OsApps\Application\Service\AppsVisit;

/** Draws the page of the Apps app that was asked for; one that is not there for this visitor is a 404 over the list it would stand in. */
#[AsPayloadHandler(payload: AppsPayload::class, resource: AppsResource::class)]
final class AppsHandler implements TypedHandlerInterface
{
    #[InjectAsReadonly]
    protected AppsVisit $visit;

    #[InjectAsReadonly]
    protected AppsView $view;

    public function handle(AppsPayload $payload, AppsResource $resource): AppsResource
    {
        $words = OsWords::ofConsole()->throughoutThePage();
        $keeper = $this->visit->keeper();
        $siteId = $this->visit->siteId();
        if ($keeper === null || $siteId === null) {
            return $resource->asNobody($words);
        }
        $resource->afterAChange($payload->isChanged());
        $person = $payload->refOf(AppsPayload::PERSON);
        if ($person !== null) {
            $found = $this->view->person($keeper, $siteId, $person, $words);

            return $found === null ? self::missing($resource)->asNoPerson($words) : $resource->asPerson($words, $found);
        }
        $group = $payload->refOf(AppsPayload::GROUP);
        if ($group !== null || ($payload->getRef() === '' && $payload->getWindow() === 'groups')) {
            $found = $group === null ? null : $this->view->group($keeper, $siteId, $group, $words);

            return $found !== null
                ? $resource->asGroup($words, $found)
                : ($group === null ? $resource : self::missing($resource))->asGroups($words, $this->view->groups($keeper, $siteId), $siteId === '' && $this->visit->hasSites(), missing: $group !== null);
        }

        return $this->app($keeper, $siteId, $payload->getRef(), $words, $resource);
    }

    private function app(AppAccessSubject $keeper, string $siteId, string $name, OsWords $words, AppsResource $resource): AppsResource
    {
        $one = $name === '' ? null : $this->view->app($keeper, $siteId, $name, $words);
        if ($one !== null) {
            return $resource->asApp($words, $one, $keeper->owner, $this->view->groupsToGrant($keeper, $siteId, $name) !== []);
        }

        return ($name === '' ? $resource : self::missing($resource))
            ->asList($words, $this->view->apps($keeper, $siteId, $words), $this->visit->hasSites() ? $siteId : null, $name === '' ? null : $name);
    }

    private static function missing(AppsResource $resource): AppsResource
    {
        $resource->setStatusCode(404);

        return $resource;
    }
}
