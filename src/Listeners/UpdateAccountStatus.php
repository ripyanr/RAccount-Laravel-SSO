<?php

namespace ReducatesAccount\Sso\Listeners;

use ReducatesAccount\Sso\Events\UserCreated;
use ReducatesAccount\Sso\Events\UserDeleted;
use ReducatesAccount\Sso\Events\UserEvent;
use ReducatesAccount\Sso\Events\UserReactivated;
use ReducatesAccount\Sso\Events\UserSuspended;
use ReducatesAccount\Sso\Models\LinkedAccount;

class UpdateAccountStatus
{
    /**
     * Only the status-defining events map to a status. `user.updated` is
     * deliberately absent: profile edits refresh the snapshot without
     * resurrecting an account that was suspended or deleted server-side.
     *
     * @var array<class-string<UserEvent>, string>
     */
    private const STATUS_BY_EVENT = [
        UserCreated::class => LinkedAccount::STATUS_ACTIVE,
        UserReactivated::class => LinkedAccount::STATUS_ACTIVE,
        UserSuspended::class => LinkedAccount::STATUS_SUSPENDED,
        UserDeleted::class => LinkedAccount::STATUS_DELETED,
    ];

    public function handle(UserEvent $event): void
    {
        $sub = $event->payload->sub();

        if ($sub === null) {
            return;
        }

        $account = LinkedAccount::query()->where('reducates_account_sub', $sub)->first();

        if ($account === null) {
            return;
        }

        $account->forceFill(array_merge(
            array_key_exists($event::class, self::STATUS_BY_EVENT)
                ? ['status' => self::STATUS_BY_EVENT[$event::class]]
                : [],
            $this->snapshot($event->payload->data),
        ))->save();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function snapshot(array $data): array
    {
        $changes = [];

        if (array_key_exists('name', $data)) {
            $changes['name'] = $data['name'];
        }
        if (array_key_exists('email', $data)) {
            $changes['email'] = $data['email'];
        }
        if (array_key_exists('picture', $data)) {
            $changes['picture_url'] = $data['picture'];
        }

        return $changes;
    }
}
