<?php

namespace App\Support\Audit;

use App\Models\User;
use Closure;
use Illuminate\Contracts\Auth\Factory as AuthFactory;

final class EnterpriseActorContext
{
    /** @var list<EnterpriseActor> */
    private array $stack = [];

    public function __construct(private readonly AuthFactory $auth) {}

    public function resolve(): ?EnterpriseActor
    {
        $explicit = $this->explicit();
        if ($explicit !== null) {
            return $explicit;
        }

        $user = $this->auth->guard()->user();
        if ($user instanceof User) {
            return EnterpriseActor::human($user);
        }

        return null;
    }

    public function current(): EnterpriseActor
    {
        $actor = $this->resolve();
        if ($actor !== null) {
            return $actor;
        }

        $console = app()->runningInConsole();

        return EnterpriseActor::system(
            'SYSTEM_UNATTENDED',
            'No authenticated or explicitly scoped actor was available',
            $console ? 'background-process' : 'system-process',
            ['runtime' => $console ? 'console' : 'http']
        );
    }

    public function explicit(): ?EnterpriseActor
    {
        return $this->stack === [] ? null : $this->stack[array_key_last($this->stack)];
    }

    public function hasExplicitActor(): bool
    {
        return $this->stack !== [];
    }

    public function forExplicitUserId(int $userId): EnterpriseActor
    {
        $actor = $this->resolve();

        if ($actor === null) {
            return EnterpriseActor::humanId($userId);
        }

        return $actor;
    }

    /** @template TReturn */
    /** @param Closure(): TReturn $callback */
    /** @return TReturn */
    public function run(EnterpriseActor $actor, Closure $callback): mixed
    {
        $this->stack[] = $actor;

        try {
            return $callback();
        } finally {
            array_pop($this->stack);
        }
    }

    /** @template TReturn */
    /** @param Closure(): TReturn $callback */
    /** @return TReturn */
    public function runAsUser(User $user, Closure $callback): mixed
    {
        $actor = $this->explicit()?->forUser($user) ?? EnterpriseActor::human($user);

        return $this->run($actor, $callback);
    }
}
