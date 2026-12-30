<?php

namespace App\Support;

use App\Models\Category;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class VipCategories
{
    public static function applies(?int $clientId): bool
    {
        return $clientId && DB::table('clients as c')->join('branches as b', 'b.client_id', '=', 'c.id')
            ->where('c.id', $clientId)->where('b.id', 4)
            ->whereRaw("LOWER(TRIM(c.name)) = 'vip pharmacy'")->exists();
    }

    public static function key(string $name): string
    {
        return mb_strtolower(preg_replace('/[\s\p{Z}\p{Pd}]+/u', '', $name));
    }

    public static function save(int $clientId, array $values, ?Category $editing = null, bool $reuse = false): Category
    {
        return DB::transaction(function () use ($clientId, $values, $editing, $reuse) {
            // Serialize VIP category writers even when there is no matching category yet.
            DB::table('clients')->where('id', $clientId)->lockForUpdate()->firstOrFail();
            $categories = Category::where('client_id', $clientId)->orderByDesc('is_active')
                ->orderByDesc('id')->lockForUpdate()->get();
            $category = $editing ? $categories->findOrFail($editing->id) : new Category(['client_id' => $clientId]);
            $key = self::key($values['name']);
            if ($key === '') {
                throw ValidationException::withMessages(['name' => 'Enter a category name, not just spaces or hyphens.']);
            }
            $match = $categories->first(fn ($other) => !$other->is($category) && self::key($other->name) === $key);
            if ($match && $reuse) {
                if (!$match->is_active) {
                    $match->update(['is_active' => true]);
                }
                return $match;
            }

            // The retired alias must not prevent editing the retained active category.
            $same = $editing && self::key($category->name) === $key;
            if ($match && (!$same || (!$category->is_active && $values['is_active']))) {
                throw ValidationException::withMessages(['name' => "This category already exists as {$match->name}. Use the existing category."]);
            }
            $category->fill($values);
            $category->save();

            return $category;
        });
    }
}
