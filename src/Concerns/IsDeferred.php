<?php

declare(strict_types=1);

namespace AchyutN\FilamentStorageMonitor\Concerns;

use Closure;
use Filament\Support\Concerns\EvaluatesClosures;

trait IsDeferred
{
    use EvaluatesClosures;

    protected bool|Closure|null $defer = null;

    final public function defer(bool|Closure|null $condition = true): static
    {
        $this->defer = $condition;

        return $this;
    }

    final public function getDefer(): ?bool
    {
        return $this->defer === null ? null : (bool) $this->evaluate($this->defer);
    }
}
