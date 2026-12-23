<?php

namespace ReducatesAccount\Sso\Resolvers;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use ReducatesAccount\Sso\Client\Dto\UserInfo;
use ReducatesAccount\Sso\Contracts\UserResolver;
use ReducatesAccount\Sso\Exceptions\AccountLinkageDenied;
use ReducatesAccount\Sso\Exceptions\EmailNotVerified;
use ReducatesAccount\Sso\Models\LinkedAccount;

class DefaultUserResolver implements UserResolver
{
    public function resolve(UserInfo $userinfo): Authenticatable
    {
        return DB::transaction(function () use ($userinfo): Authenticatable {
            $account = LinkedAccount::query()
                ->where('reducates_account_sub', $userinfo->sub)
                ->lockForUpdate()
                ->first();

            if ($account instanceof LinkedAccount) {
                /** @var Authenticatable|null $user */
                $user = $account->user;

                if ($user === null) {
                    // Stale link (local user deleted) — start over below.
                    $account->delete();
                } else {
                    if (! $account->isActive()) {
                        throw new AccountLinkageDenied(
                            "The Reducates Account identity {$userinfo->sub} is {$account->status} on this application.",
                        );
                    }

                    $account->forceFill($this->snapshot($userinfo))->save();

                    return $user;
                }
            }

            if (config('reducates-account-sso.user.require_verified_email') && $userinfo->emailVerified !== true) {
                throw new EmailNotVerified(
                    'The Reducates Account identity has no verified email address; cannot link or provision an account.',
                );
            }

            if ($userinfo->email !== null) {
                $existing = $this->findExistingUser($userinfo->email);

                if ($existing !== null) {
                    if (config('reducates-account-sso.user.auto_link_verified_email') !== true) {
                        throw new AccountLinkageDenied(
                            "A local account already exists for {$userinfo->email}; automatic linking is disabled.",
                        );
                    }

                    if ($userinfo->emailVerified !== true) {
                        throw new AccountLinkageDenied(
                            "A local account already exists for {$userinfo->email}; the Reducates Account email address is not verified.",
                        );
                    }

                    $this->createAccount($existing, $userinfo);

                    return $existing;
                }
            }

            $user = $this->createLocalUser($userinfo);
            $this->createAccount($user, $userinfo);

            return $user;
        });
    }

    /**
     * @return array<string, string|null>
     */
    private function snapshot(UserInfo $userinfo): array
    {
        return [
            'name' => $userinfo->name,
            'email' => $userinfo->email,
            'picture_url' => $userinfo->picture,
        ];
    }

    private function createAccount(Authenticatable $user, UserInfo $userinfo): LinkedAccount
    {
        return LinkedAccount::query()->updateOrCreate(
            ['reducates_account_sub' => $userinfo->sub],
            array_merge($this->snapshot($userinfo), [
                'user_type' => LinkedAccount::morphTypeFor($user),
                'user_id' => $user->getAuthIdentifier(),
                'status' => LinkedAccount::STATUS_ACTIVE,
            ]),
        );
    }

    private function findExistingUser(string $email): ?Authenticatable
    {
        $model = (string) config('reducates-account-sso.user.model');
        $column = (string) config('reducates-account-sso.user.email_column', 'email');

        /** @var Authenticatable|null $user */
        $user = $model::query()
            ->whereRaw("LOWER({$column}) = ?", [mb_strtolower($email)])
            ->first();

        return $user;
    }

    private function createLocalUser(UserInfo $userinfo): Authenticatable
    {
        $model = (string) config('reducates-account-sso.user.model');

        $attributes = [];
        foreach ((array) config('reducates-account-sso.user.attributes', ['name' => 'name', 'email' => 'email']) as $column => $property) {
            $value = $userinfo->{$property} ?? null;
            if ($value !== null) {
                $attributes[$column] = $value;
            }
        }

        /** @var Authenticatable $user */
        $user = $model::create($attributes);

        return $user;
    }
}
