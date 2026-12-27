<?php

declare(strict_types=1);

namespace Pulsenote\Resource;

use Pulsenote\Clear;
use Pulsenote\Internal\Operation;
use Pulsenote\Model\StatusPage;
use Pulsenote\Model\StatusPageMonitorInput;

/**
 * Public status pages at `pulsenote.eu/status/<slug>`, built from your
 * monitors. The page shows names, state, uptime and incidents — never a
 * monitor's URL or ping token.
 *
 * Wherever a list of monitors is taken, each entry is a
 * {@see StatusPageMonitorInput} or a bare monitor id.
 *
 * Reached as `$pulsenote->statusPages`.
 */
final class StatusPages extends Resource
{
    /**
     * @return list<StatusPage>
     */
    #[Operation('listStatusPages', 'GET', '/api/v1/status-pages')]
    public function list(): array
    {
        return array_map(
            static fn (array $row): StatusPage => StatusPage::fromArray($row),
            $this->transport->requestList('GET', '/api/v1/status-pages'),
        );
    }

    /**
     * Create a status page. It stays unpublished unless `isPublished: true`.
     *
     * @param string|null                              $slug     3–48 lowercase letters, digits and hyphens. Derived from the title when omitted.
     * @param list<StatusPageMonitorInput|string>|null $monitors Monitors to show, in order.
     *
     * @throws \Pulsenote\Exception\ConflictException The slug is taken.
     * @throws \Pulsenote\Exception\ApiException      403 when the plan's status-page limit is reached.
     */
    #[Operation('createStatusPage', 'POST', '/api/v1/status-pages')]
    public function create(
        string $title,
        ?string $slug = null,
        ?string $description = null,
        ?bool $isPublished = null,
        ?array $monitors = null,
    ): StatusPage {
        return StatusPage::fromArray($this->transport->requestObject(
            'POST',
            '/api/v1/status-pages',
            body: [
                'title' => $title,
                'slug' => $slug,
                'description' => $description,
                'isPublished' => $isPublished,
                'monitors' => $monitors === null ? null : StatusPageMonitorInput::listToPayload($monitors),
            ],
        ));
    }

    /**
     * @throws \Pulsenote\Exception\NotFoundException No such status page for this tenant.
     */
    #[Operation('getStatusPage', 'GET', '/api/v1/status-pages/{id}')]
    public function get(string $id): StatusPage
    {
        return StatusPage::fromArray($this->transport->requestObject(
            'GET',
            $this->path('/api/v1/status-pages/{id}', ['id' => $id]),
        ));
    }

    /**
     * Change title, slug, description, publication and (optionally) the full
     * monitor list, all in one transaction. Changing the slug retires the old
     * address; only this account can take it back for 30 days.
     *
     * @param string|Clear|null                        $description {@see Clear::Value} removes it.
     * @param list<StatusPageMonitorInput|string>|null $monitors    The full list, replacing what the page had.
     */
    #[Operation('updateStatusPage', 'PATCH', '/api/v1/status-pages/{id}')]
    public function update(
        string $id,
        ?string $title = null,
        ?string $slug = null,
        string|Clear|null $description = null,
        ?bool $isPublished = null,
        ?array $monitors = null,
    ): StatusPage {
        return StatusPage::fromArray($this->transport->requestObject(
            'PATCH',
            $this->path('/api/v1/status-pages/{id}', ['id' => $id]),
            body: [
                'title' => $title,
                'slug' => $slug,
                'description' => $description,
                'isPublished' => $isPublished,
                'monitors' => $monitors === null ? null : StatusPageMonitorInput::listToPayload($monitors),
            ],
        ));
    }

    /**
     * Delete a status page. Its monitors stay.
     */
    #[Operation('deleteStatusPage', 'DELETE', '/api/v1/status-pages/{id}')]
    public function delete(string $id): void
    {
        $this->transport->requestVoid('DELETE', $this->path('/api/v1/status-pages/{id}', ['id' => $id]));
    }

    /**
     * Replace the page's monitors — attach, detach and reorder in one call.
     *
     * @param list<StatusPageMonitorInput|string> $monitors The full list, in display order.
     */
    #[Operation('setStatusPageMonitors', 'PUT', '/api/v1/status-pages/{id}/monitors')]
    public function setMonitors(string $id, array $monitors): StatusPage
    {
        return StatusPage::fromArray($this->transport->requestObject(
            'PUT',
            $this->path('/api/v1/status-pages/{id}/monitors', ['id' => $id]),
            body: ['monitors' => StatusPageMonitorInput::listToPayload($monitors)],
        ));
    }

    /**
     * Add one monitor at the end of the page.
     *
     * @param string|null $displayName The name the public sees. Defaults to the monitor's name.
     *
     * @throws \Pulsenote\Exception\ConflictException The monitor is already on the page.
     */
    #[Operation('attachStatusPageMonitor', 'POST', '/api/v1/status-pages/{id}/monitors')]
    public function attachMonitor(string $id, string $monitorId, ?string $displayName = null): StatusPage
    {
        return StatusPage::fromArray($this->transport->requestObject(
            'POST',
            $this->path('/api/v1/status-pages/{id}/monitors', ['id' => $id]),
            body: (new StatusPageMonitorInput($monitorId, $displayName))->toPayload(),
        ));
    }

    /**
     * Take one monitor off the page. The monitor itself is not touched.
     */
    #[Operation('detachStatusPageMonitor', 'DELETE', '/api/v1/status-pages/{id}/monitors/{monitorId}')]
    public function detachMonitor(string $id, string $monitorId): StatusPage
    {
        return StatusPage::fromArray($this->transport->requestObject(
            'DELETE',
            $this->path('/api/v1/status-pages/{id}/monitors/{monitorId}', ['id' => $id, 'monitorId' => $monitorId]),
        ));
    }
}
