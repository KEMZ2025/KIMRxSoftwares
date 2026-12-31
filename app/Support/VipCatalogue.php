<?php

namespace App\Support;

use App\Models\Product;
use App\Models\Unit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class VipCatalogue
{
    public static function unitKey(string $name): string
    {
        $key = preg_replace('/\s+/u', '', mb_strtolower($name));
        return match ($key) {
            'tabs', 'tab', 'tablets', 'eachtablet' => 'tablet',
            'caps', 'cap', 'capsules', 'eachcapsule' => 'capsule',
            'injectables' => 'injectable',
            'creams' => 'cream',
            'tools/device', 'tools/devices', 'tool/devices' => 'tool/device',
            'syrup/susp.', 'syrups/suspension', 'syrups/suspensions' => 'syrup/suspension',
            default => $key,
        };
    }

    public static function unit(int $client, array $values, ?Unit $edit = null, bool $reuse = false): Unit
    {
        return DB::transaction(function () use ($client, $values, $edit, $reuse) {
            DB::table('clients')->where('id', $client)->lockForUpdate()->firstOrFail();
            $units = Unit::where('client_id', $client)->orderByDesc('is_active')->orderBy('id')->lockForUpdate()->get();
            $unit = $edit ? $units->findOrFail($edit->id) : new Unit(['client_id' => $client]);
            $key = self::unitKey($values['name']);
            $match = $units->first(fn ($u) => !$u->is($unit) && self::unitKey($u->name) === $key);
            if ($match && $reuse) {
                if (!$match->is_active) {
                    $match->update(['is_active' => true]);
                }
                return $match;
            }
            if ($match && (!$edit || self::unitKey($unit->name) !== $key || (!$unit->is_active && $values['is_active']))) {
                throw ValidationException::withMessages(['name' => "Unit already exists: {$match->name} (#{$match->id})."]);
            }
            $unit->fill($values)->save();
            return $unit;
        });
    }

    public static function checkImportIdentity(?Product $existing, array $row): ?string
    {
        if (!$existing) {
            return null;
        }
        foreach (['name', 'strength', 'barcode'] as $key) {
            if (VipCategories::key((string) $existing->$key) !== VipCategories::key((string) $row[$key])) {
                return "Import would change {$key} on product #{$existing->id}. Check the existing record first.";
            }
        }
        return null;
    }

    private static function doses(string $text): array
    {
        preg_match_all('~(?<![\d.])(\d+(?:\.\d+)?)\s*(mcg|mg|g|iu|%)(?![a-z])~i', $text, $matches, PREG_SET_ORDER);
        return array_map(fn ($m) => (float) $m[1].strtolower($m[2]), $matches);
    }

    public static function warnings(string $name, ?string $strength, string $unit): array
    {
        $warnings = [];
        $a = self::doses($name);
        $b = self::doses((string) $strength);
        if ($a && $b && array_values(array_unique($a)) !== array_values(array_unique($b))) {
            $warnings[] = "Strength in the name differs from {$strength}. Check the pack, units and combination ingredients.";
        }

        $key = self::unitKey($unit);
        $forms = [
            'tablet' => '~\b(?:tabs?|tablets?)\b~i',
            'capsule' => '~\b(?:caps?|capsules?)\b~i',
            'liquid' => '~(?:/\s*\d*\s*ml\b|\b(?:syrup|suspension|drops?)\b)~i',
            'topical' => '~\b(?:cream|ointment|gel)\b~i',
            'injectable' => '~\b(?:inj|injection|injectable)\b~i',
        ];
        $selected = match ($key) {
            'syrup', 'syrup/suspension', 'drops', 'drop' => 'liquid',
            'cream', 'ointment', 'cream/ointment' => 'topical',
            default => $key,
        };
        if (isset($forms[$selected]) && !preg_match($forms[$selected], $name)) {
            foreach ($forms as $pattern) {
                if (preg_match($pattern, $name)) {
                    $warnings[] = "Product form may not match unit {$unit}. Check the packaging.";
                    break;
                }
            }
        }
        return $warnings;
    }

    // All VIP catalogue writers take the same client lock before comparing identities.
    public static function save(array $values, ?Product $edit, ?Request $request): Product
    {
        if ($request) {
            $request->validate(['strength' => 'nullable|string|max:255', 'barcode' => 'nullable|string|max:255',
                'unit_id' => 'nullable|integer']);
        }
        $client = $edit?->client_id ?? $values['client_id'];
        $branch = $edit ? $edit->branch_id : $values['branch_id'];
        return DB::transaction(function () use ($client, $branch, $values, $edit, $request) {
            DB::table('clients')->where('id', $client)->lockForUpdate()->firstOrFail();
            $product = $edit ? Product::where('client_id', $client)->where('branch_id', $branch)
                ->lockForUpdate()->findOrFail($edit->id) : new Product();
            if (!$request && ($conflict = self::checkImportIdentity($edit ? $product : null, $values))) {
                throw ValidationException::withMessages(['import_file' => $conflict]);
            }
            $product->fill($values);
            $reactivating = $edit && $product->isDirty('is_active') && $product->is_active;
            if (!$edit || $reactivating || $product->isDirty(['name', 'barcode', 'unit_id', 'strength'])) {
                $unit = Unit::where('client_id', $client)->whereKey($product->unit_id)->first();
                if (!$unit) {
                    throw ValidationException::withMessages(['unit_id' => 'Choose a unit from this pharmacy.']);
                }
                $warnings = self::warnings($product->name, $product->strength, $unit->name);
                $barcode = trim((string) $product->barcode);
                $key = VipCategories::key($product->name);
                $matches = Product::where('client_id', $client)->where('branch_id', $branch)
                    ->when($edit, fn ($q) => $q->whereKeyNot($edit->id))
                    ->where(function ($q) use ($barcode, $key) {
                        $q->whereRaw("LOWER(REPLACE(REPLACE(name,' ',''),'-','')) = ?", [$key]);
                        if ($barcode !== '') {
                            $q->orWhereRaw('LOWER(TRIM(barcode)) = ?', [mb_strtolower($barcode)]);
                        }
                    })->with('unit')->orderBy('id')->get();
                foreach ($matches as $other) {
                    $label = "#{$other->id} {$other->name}".($other->is_active ? '' : ' (inactive)');
                    $otherCode = trim((string) $other->barcode);
                    if ($barcode !== '' && mb_strtolower($barcode) === mb_strtolower($otherCode)) {
                        throw ValidationException::withMessages(['barcode' => "Barcode already belongs to {$label}."]);
                    }
                    $sameStrength = VipCategories::key((string) $other->strength) === VipCategories::key((string) $product->strength);
                    $sameUnit = self::unitKey((string) $other->unit?->name) === self::unitKey($unit->name);
                    if ($sameStrength && $sameUnit && $barcode === $otherCode) {
                        throw ValidationException::withMessages(['name' => "Product already exists: {$label}. Use the existing product or specify a distinct pack or variant."]);
                    }
                    $warnings[] = "Similar product: {$label}. Verify this is a separate variant.";
                }
                if ($warnings) {
                    self::review($request, $product, $unit, $warnings);
                }
            }
            $product->save();
            return $product;
        });
    }

    private static function review(?Request $request, Product $product, Unit $unit, array $warnings): void
    {
        $message = implode(' ', $warnings);
        if (!$request) {
            throw ValidationException::withMessages(['import_file' => "{$product->name}: {$message} Review the product individually before importing."]);
        }
        $token = hash_hmac('sha256', json_encode([
            $request->user()->id, $request->path(), $product->id, $product->client_id, $product->branch_id,
            $product->name, $product->strength, $product->barcode, $request->input('unit_id'), $unit->name, $warnings,
        ], JSON_THROW_ON_ERROR), config('app.key'));
        $confirmation = $request->input('catalogue_review');
        if (is_string($confirmation) && hash_equals($token, $confirmation)) {
            return;
        }
        if ($request->expectsJson()) {
            throw new \Illuminate\Http\Exceptions\HttpResponseException(response()->json([
                'message' => $message, 'catalogue_review' => $token,
            ], 422));
        }
        $request->session()->flash('vip_catalogue_review', $token);
        throw ValidationException::withMessages(['catalogue_review' => $message]);
    }
}
