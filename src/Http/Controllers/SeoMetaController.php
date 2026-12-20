<?php

namespace Bubmap\Seo\Http\Controllers;

use Bubmap\Seo\Builders\SeoBuilder;
use Bubmap\Seo\Http\Requests\UpdateSeoRequest;
use Bubmap\Seo\Http\Resources\SeoMetaResource;
use Bubmap\Seo\Models\SeoMeta;
use Bubmap\Seo\Support\SeoSubjectRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Routing\Controller;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;

/**
 * Reads and writes one record's SEO override.
 *
 * The subject arrives as its config alias rather than a class name, so the
 * URL survives a rename. Reads and writes are gated on the same permission:
 * an editor who may see the panel's preview is the one who may pin values.
 */
class SeoMetaController extends Controller
{
    public function __construct(
        private readonly SeoBuilder $builder,
        private readonly SeoSubjectRegistry $subjects,
    ) {}

    public function show(string $subject, int $id): SeoMetaResource
    {
        Gate::authorize('manage', SeoMeta::class);

        return SeoMetaResource::make($this->builder->state($this->resolve($subject, $id)));
    }

    public function update(UpdateSeoRequest $request, string $subject, int $id): SeoMetaResource
    {
        Gate::authorize('manage', SeoMeta::class);

        $record = $this->resolve($subject, $id);

        // The file is handled through the media library rather than stored as
        // a column, so it is taken out of the copy the row is filled with.
        $values = $this->normalize(Arr::except(
            $request->validated(),
            ['og_image', 'remove_og_image'],
        ));

        $record->loadMissing('seoMeta');

        /** @var SeoMeta|null $override */
        $override = $record->getRelation('seoMeta');

        // An image is a reason to create a row even when every text field is
        // blank: the social card is the override.
        if ($override === null && (! $this->allBlank($values) || $request->hasFile('og_image'))) {
            $override = $this->createOverride($record, $values);
        }

        if ($override instanceof SeoMeta) {
            $override->fill($values);

            // A save through the panel is a person confirming the row, so a
            // draft prepared by the batch stops being one.
            $override->is_draft = false;

            $this->syncImage($override, $request);
            $this->persist($override);
        }

        // The builder reads the relation, so a write that created, changed or
        // removed the row has to leave the model with the fresh one.
        $record->load('seoMeta');

        return SeoMetaResource::make($this->builder->state($record));
    }

    /**
     * Insert the first override, tolerating a save the other tab won.
     *
     * Two PUTs that both see no row would both insert and one would hit the
     * table's unique (seoable_type, seoable_id) index. The loser's write is
     * applied as an update to the row the winner created.
     *
     * The relation is spelled out instead of a dynamic `seoMeta()` call so the
     * write does not rely on a method the trait happens to expose.
     *
     * @param  array<string, string|null>  $values
     */
    private function createOverride(Model $record, array $values): SeoMeta
    {
        $relation = $record->morphOne(SeoMeta::class, 'seoable');

        try {
            return $relation->create($values);
        } catch (UniqueConstraintViolationException) {
            $relation->update($values);

            return $relation->firstOrFail();
        }
    }

    /**
     * Reconcile the row's social card image with what the panel sent.
     *
     * The collection is single-file, so an upload replaces the previous card.
     * A removal is only honoured when the panel asked for it, because an
     * untouched file input sends nothing at all.
     */
    private function syncImage(SeoMeta $override, UpdateSeoRequest $request): void
    {
        if ($request->boolean('remove_og_image')) {
            $override->clearMediaCollection('og_image');
        }

        if ($request->hasFile('og_image')) {
            $override->addMediaFromRequest('og_image')->toMediaCollection('og_image');
        }
    }

    /**
     * Save, unless the row has become an empty exception with no social card
     * image to justify it: the table stores exceptions, so it may go.
     */
    private function persist(SeoMeta $override): void
    {
        if ($this->isEmpty($override) && $override->getMedia('og_image')->isEmpty()) {
            $override->delete();

            return;
        }

        $override->save();
    }

    /**
     * A blank cell is how the panel asks for the derived value back, so an
     * empty string is stored as null rather than as an override that renders
     * nothing.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, string|null>
     */
    private function normalize(array $values): array
    {
        $normalized = [];

        foreach ($values as $field => $value) {
            $normalized[$field] = is_string($value) && trim($value) !== '' ? $value : null;
        }

        return $normalized;
    }

    /**
     * @param  array<string, string|null>  $values
     */
    private function allBlank(array $values): bool
    {
        foreach ($values as $value) {
            if ($value !== null) {
                return false;
            }
        }

        return true;
    }

    private function isEmpty(SeoMeta $override): bool
    {
        foreach (SeoMeta::OVERRIDE_FIELDS as $field) {
            if ($override->getAttribute($field) !== null) {
                return false;
            }
        }

        return true;
    }

    /**
     * Bind the alias and the id to a curated record.
     *
     * An alias the host has not registered, a missing row or a model without
     * the override relation is a 404 rather than a half-working endpoint.
     */
    private function resolve(string $alias, int $id): Model
    {
        $class = $this->subjects->classFor($alias);

        abort_if($class === null, 404);

        $record = $class::query()->findOrFail($id);

        abort_unless(method_exists($record, 'seoMeta'), 404);

        return $record;
    }
}
