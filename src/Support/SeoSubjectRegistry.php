<?php

namespace Bubmap\Seo\Support;

use Illuminate\Database\Eloquent\Model;

/**
 * The curated models, read once from config and addressed by a stable alias.
 *
 * The alias is what the admin URLs speak, so renaming a class never strands a
 * bookmark or a client call. Which models are worth an override is a property
 * of the host, so the list ships empty and the host fills it.
 */
final class SeoSubjectRegistry
{
    /**
     * @var array<string, class-string<Model>>|null
     */
    private ?array $subjects = null;

    /**
     * @return array<string, class-string<Model>>
     */
    public function all(): array
    {
        if ($this->subjects !== null) {
            return $this->subjects;
        }

        /** @var array<string, class-string<Model>> $subjects */
        $subjects = [];

        foreach ((array) config('seo.subjects', []) as $alias => $class) {
            if (! is_string($alias) || ! is_string($class)) {
                continue;
            }

            if (! is_subclass_of($class, Model::class)) {
                continue;
            }

            $subjects[$alias] = $class;
        }

        return $this->subjects = $subjects;
    }

    /**
     * @return class-string<Model>|null
     */
    public function classFor(string $alias): ?string
    {
        return $this->all()[$alias] ?? null;
    }

    /**
     * The alias a model was registered under, when it was registered at all.
     */
    public function aliasFor(Model|string $subject): ?string
    {
        $class = $subject instanceof Model ? $subject::class : $subject;

        foreach ($this->all() as $alias => $modelClass) {
            if ($modelClass === $class) {
                return $alias;
            }
        }

        return null;
    }

    /**
     * Drop the memoized map.
     *
     * Tests and long-running workers change config between requests; the
     * registry must not keep answering from the config it first saw.
     */
    public function refresh(): void
    {
        $this->subjects = null;
    }
}
