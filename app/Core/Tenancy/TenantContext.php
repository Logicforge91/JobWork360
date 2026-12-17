<?php

namespace App\Core\Tenancy;

/**
 * Request-scoped tenant context for workspace-aware application services.
 */
final class TenantContext
{
    private ?string $tenantId = null;

    public function establish(string|int $tenantId): void
    {
        $tenantId = trim((string) $tenantId);

        if ($tenantId === '') {
            throw new \InvalidArgumentException('A tenant id is required.');
        }

        $this->tenantId = $tenantId;
    }

    public function id(): ?string
    {
        return $this->tenantId;
    }

    public function requireId(): string
    {
        return $this->tenantId ?? throw new \LogicException('No tenant has been established for this request.');
    }

    public function clear(): void
    {
        $this->tenantId = null;
    }
}
