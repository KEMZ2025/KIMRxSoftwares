<?php

namespace App\Support;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

final class TransactionSubmission
{
    // Drawer and expense forms have no single parent invoice to lock.
    public static function forBranch(Request $request, string $operation, callable $save): mixed
    {
        return DB::transaction(function () use ($request, $operation, $save) {
            $user = $request->user();
            $branch = DB::table('branches')->where('client_id', $user->client_id)
                ->where('id', $user->branch_id)->lockForUpdate()->first();
            abort_unless($branch, 403);
            self::claim($request, $operation);

            return $save();
        });
    }

    // The unique insert and the business changes must commit or roll back together.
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
            Log::notice('Blocked repeated transaction submission', $context);
            throw ValidationException::withMessages([
                'submission_token' => 'This form was already saved. Nothing was posted again. Check the saved record before starting a new entry.',
            ]);
        }
    }

    // Call after locking the invoice or branch. A newer match invalidates the previous review.
    public static function reviewMatch(Request $request, Builder $matches, string $label, float $amount): void
    {
        $user = $request->user();
        $match = $matches->where('client_id', $user->client_id)->where('branch_id', $user->branch_id)
            ->where('amount', round($amount, 2))->latest('id')->lockForUpdate()->first(['id']);
        if (!$match) {
            return;
        }

        $key = hash_hmac('sha256', json_encode([
            $user->id, $request->path(), $request->input('submission_token'), $match->id,
            $request->except(['_token', 'confirm_match']),
        ], JSON_THROW_ON_ERROR), config('app.key'));
        if ($request->input('confirm_match') === $key) {
            return;
        }

        $request->session()->flash('transaction_review', ['key' => $key, 'route' => $request->route()->getName()]);
        $value = number_format($amount, 2);
        throw ValidationException::withMessages([
            'confirm_match' => "Possible duplicate: $label #{$match->id} for UGX $value already exists on this date. Nothing was posted. Check the record before confirming a separate entry.",
        ]);
    }
}
