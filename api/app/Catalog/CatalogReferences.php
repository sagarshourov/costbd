<?php

namespace App\Catalog;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** One lookup snapshot per request. Identical leaf names can have different parents. */
final class CatalogReferences
{
    public const TYPES = ['category', 'brand', 'store'];

    private array $index = [];

    private array $records = [];

    private array $options = [];

    public function __construct()
    {
        $categories = DB::table('categories')->orderBy('name')->get(['id', 'name', 'parent_id'])->keyBy('id');
        foreach ($categories as $category) {
            $parts = [];
            $seen = [];
            for ($node = $category; $node; $node = $categories->get($node->parent_id)) {
                if (isset($seen[$node->id])) {
                    continue 2;
                }
                $seen[$node->id] = true;
                array_unshift($parts, $node->name);
            }
            $this->add('category', $category, implode(' > ', $parts));
            // The source often omits the department, e.g. Kitchen Appliances > Blender.
            while (count($parts) > 1) {
                array_shift($parts);
                $this->index['category'][self::key(implode(' > ', $parts))][] = $category->id;
            }
        }
        foreach (DB::table('brands')->where('active', true)->orderBy('name')->get(['id', 'name']) as $brand) {
            $this->add('brand', $brand, $brand->name);
        }
        foreach (DB::table('stores')->orderBy('name')->get(['id', 'name', 'active', 'host', 'fresh_minutes']) as $store) {
            $this->add('store', $store, $store->name);
        }
    }

    private static function key(string $text): string
    {
        return Str::lower(Str::squish(preg_replace('/\s*>\s*/u', ' > ', $text)));
    }

    private function add(string $type, object $row, string $label): void
    {
        $this->records[$type][$row->id] = $row;
        $this->index[$type][self::key($label)][] = $row->id;
        $this->options[$type][] = ['id' => $row->id, 'label' => $label, 'host' => $row->host ?? null,
            'active' => (bool) ($row->active ?? true)];
    }

    private function match(string $type, string $value): array
    {
        $key = self::key($value);
        $ids = $this->index[$type][$key] ?? [];
        $parent = [];
        if (! $ids && $type === 'category' && str_contains($key, ' > ')) {
            $parent = $this->index[$type][Str::beforeLast($key, ' > ')] ?? [];
        }

        return ['value' => $value, 'id' => count($ids) === 1 ? $ids[0] : null,
            'ambiguous' => count($ids) > 1, 'parent' => count($parent) === 1 ? $parent[0] : null];
    }

    public function review(array $values): array
    {
        $result = [];
        foreach (self::TYPES as $type) {
            $result[$type] = ['options' => $this->options[$type] ?? [],
                'matches' => array_map(fn ($name) => $this->match($type, $name), $values[$type])];
        }

        return $result;
    }

    public function resolve(string $type, array $row): object
    {
        $name = $row[$type];
        $id = $row[$type.'_id'] ?? null;
        if (! $id) {
            $match = $this->match($type, $name);
            abort_if($match['ambiguous'], 422, "Multiple matches for $type “{$name}”. Select a record.");
            $id = $match['id'];
        }

        return $this->records[$type][$id] ?? abort(422, "No matching $type for “{$name}”. Check the mapping.");
    }
}
