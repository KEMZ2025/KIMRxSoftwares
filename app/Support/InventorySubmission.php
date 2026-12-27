<?php

namespace App\Support;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

final class InventorySubmission
{
    // The unique insert and the inventory changes must commit or roll back together.
    public static function claim(Request $request, string $operation): void
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('Submission protection requires a transaction.');
        }

        $input = $request->validate(['submission_token' => ['required', 'uuid']], [
            'submission_token.*' => 'This form is outdated. Review the details before saving again.',
        ]);
        $user = $request->user();
        $context = [
            'client_id' => $user->client_id,
            'branch_id' => $user->branch_id,
            'user_id' => $user->id,
            'operation' => $operation,
        ];

        try {
            DB::table('inventory_submissions')->insert($context + [
                'token' => strtolower($input['submission_token']),
                'created_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException $e) {
            Log::notice('Blocked repeated inventory submission', $context);
            throw ValidationException::withMessages([
                'submission_token' => 'This form was already saved. Nothing was posted again. Check the saved record before starting a new entry.',
            ]);
        }
    }
}
