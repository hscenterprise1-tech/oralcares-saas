<?php

namespace App\Services\Reception;

use App\Models\Clinic;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use LogicException;
use Throwable;

/**
 * One result per request key (`intake_submissions`): registrations,
 * check-ins, and the money requests (payments, refunds, desk collections,
 * package sales).
 *
 * The screen sends a key made when the dialog or form opened. The key is
 * claimed before any work starts, so a second click, an Enter pressed twice
 * or a retried request either waits out the first ("still saving") or gets
 * its result back — it never registers, queues or charges twice. A request
 * that fails (validation, a duplicate warning, a refused payment) frees its
 * key so the same dialog can try again.
 *
 * A key belongs to one clinic, one user and one action. `$action` names the
 * operation and the record it is for (`payment:12`), so a key reused on
 * another bill, by another user or in another clinic never replays this
 * result: in this clinic it is refused, elsewhere it is simply a new key.
 *
 * A claim left behind by a process that died. For money (`$atomic`) the
 * work and the key's result commit in one transaction, so a claim with no
 * result, whose owner has been silent for {@see self::STALE_AFTER_SECONDS},
 * means nothing was committed under it. The same user's retry then takes
 * the claim over, by a compare-and-swap on the claim's own timestamp (never a
 * delete). Should the first process turn out to be alive after all, it must
 * save its result under the timestamp it claimed with; that no longer
 * matches, so its transaction is rolled back and only the retry's work
 * stands. Other requests (registration, check-in) have no such guarantee,
 * since their work and result are separate saves, and keep refusing a
 * claim with no result: they are never repeated automatically.
 */
class IntakeSubmissions
{
    /** The `intake_submissions.action` column's width. */
    private const ACTION_LENGTH = 20;

    /** How long a money claim may sit without a result before its owner is taken to be dead (beyond the lock wait and request time limits). */
    public const STALE_AFTER_SECONDS = 300;

    /**
     * `$atomic` is for money: the work and the key's result are saved in one
     * transaction, so once the payment (refund, package) is saved its key is
     * never freed — not even when something after the commit (the patient
     * message the payment triggers) fails. The retry then gets the saved
     * result, not a second payment.
     *
     * @param  Closure(): JsonResponse  $handler
     */
    public function once(Clinic $clinic, User $user, ?string $key, string $action, Closure $handler, bool $atomic = false): JsonResponse
    {
        $this->assertAction($action);

        if ($key === null || $key === '') {
            return $handler();
        }

        $claim = $this->claim($clinic, $user, $key, $action, $atomic);
        if (! isset($claim['id'])) {
            return $this->replay($claim['row'], $user, $action);
        }
        ['id' => $id, 'token' => $token] = $claim;

        $complete = function (JsonResponse $response) use ($id, $token, $atomic): void {
            if ($response->getStatusCode() < 300) {
                $this->save($id, $token, $response->getStatusCode(), $response->getContent(), $atomic);
            }
        };

        try {
            $response = $atomic
                ? DB::transaction(function () use ($handler, $complete) {
                    $response = $handler();
                    $complete($response);

                    return $response;
                })
                : $handler();
        } catch (IdempotencyClaimLost) {
            return $this->replay($this->find($clinic, $key), $user, $action);
        } catch (Throwable $e) {
            $this->release($id, $token);
            throw $e;
        }

        if ($response->getStatusCode() >= 300) {
            $this->release($id, $token);
        } elseif (! $atomic) {
            $complete($response);
        }

        return $response;
    }

    /**
     * The same guarantee for the full-page form, which answers with
     * redirects: a repeated submit is sent where the first one went, with a
     * note that the patient is already registered. `$succeeded` says whether
     * the handler did the work; any other answer (validation, a duplicate
     * warning) frees the key so the same form can try again.
     *
     * `$replayed` is the note shown on a repeated submit; `$atomic` is as
     * for `once()`.
     *
     * @param  Closure(): RedirectResponse  $handler
     * @param  Closure(): bool  $succeeded
     */
    public function onceRedirect(Clinic $clinic, User $user, string $key, string $action, Closure $handler, Closure $succeeded, string $replayed = 'This patient is already registered; the form was not saved twice.', bool $atomic = false): RedirectResponse
    {
        $this->assertAction($action);

        $claim = $this->claim($clinic, $user, $key, $action, $atomic);
        if (! isset($claim['id'])) {
            return $this->replayRedirect($claim['row'], $user, $action, $replayed);
        }
        ['id' => $id, 'token' => $token] = $claim;

        $complete = function (RedirectResponse $response) use ($id, $token, $atomic, $succeeded): void {
            if ($succeeded()) {
                $this->save($id, $token, $response->getStatusCode(), json_encode(['redirect' => $response->getTargetUrl()]), $atomic);
            }
        };

        try {
            $response = $atomic
                ? DB::transaction(function () use ($handler, $complete) {
                    $response = $handler();
                    $complete($response);

                    return $response;
                })
                : $handler();
        } catch (IdempotencyClaimLost) {
            // The rolled-back work may already have flashed its "saved" note; nothing was saved by this request.
            session()->forget('success');

            return $this->replayRedirect($this->find($clinic, $key), $user, $action, $replayed);
        } catch (Throwable $e) {
            $this->release($id, $token);
            throw $e;
        }

        if (! $succeeded()) {
            $this->release($id, $token);
        } elseif (! $atomic) {
            $complete($response);
        }

        return $response;
    }

    /**
     * Claim the key. Either this request now holds the claim (`id`, and the
     * `token` it must present to save a result), or it gets the existing
     * claim's row (`row`, null if it has gone) to answer from.
     *
     * @return array{id: int, token: string}|array{row: ?object}
     */
    private function claim(Clinic $clinic, User $user, string $key, string $action, bool $atomic): array
    {
        $row = $this->find($clinic, $key);
        if ($row) {
            return $this->takeOver($row, $user, $action, $atomic) ?? ['row' => $this->find($clinic, $key)];
        }

        $at = now();
        try {
            $id = DB::table('intake_submissions')->insertGetId([
                'clinic_id' => $clinic->id, 'user_id' => $user->id, 'idempotency_key' => $key, 'action' => $action,
                'created_at' => $at, 'updated_at' => $at,
            ]);
        } catch (UniqueConstraintViolationException) {
            return ['row' => $this->find($clinic, $key)];
        }

        return ['id' => $id, 'token' => $at->toDateTimeString()];
    }

    /**
     * A money claim with no result, left by a request that has been silent
     * for too long, taken over by the same user's retry of the same action.
     * Never a delete: the claim row stays, its timestamp is swapped only if
     * nobody else has touched it since it was read, and the previous owner
     * can no longer save a result (see the class note).
     *
     * @return array{id: int, token: string}|null null when this is not a claim to take over
     */
    private function takeOver(object $row, User $user, string $action, bool $atomic): ?array
    {
        if (! $atomic || $row->status !== null || (int) $row->user_id !== $user->id || $row->action !== $action) {
            return null;
        }

        if (CarbonImmutable::parse($row->updated_at)->greaterThan(now()->subSeconds(self::STALE_AFTER_SECONDS))) {
            return null;
        }

        $token = now()->toDateTimeString();
        $taken = DB::table('intake_submissions')->where('id', $row->id)->whereNull('status')->where('updated_at', $row->updated_at)
            ->update(['updated_at' => $token]);

        if ($taken !== 1) {
            return null;
        }

        // The key and the action only: never the amount, the patient or anything the request carried.
        Log::warning('A stale idempotency claim with no result was taken over by its retry.', ['clinic_id' => $row->clinic_id, 'action' => $row->action, 'claimed_at' => $row->updated_at]);

        return ['id' => (int) $row->id, 'token' => $token];
    }

    /**
     * Save the claim's result. A money request does this inside its own
     * transaction and, if the claim is no longer the one it holds, rolls the
     * whole request back rather than leave a second result for the same key.
     */
    private function save(int $id, string $token, int $status, string|false $response, bool $atomic): void
    {
        $saved = DB::table('intake_submissions')->where('id', $id)->whereNull('status')->where('updated_at', $token)
            ->update(['status' => $status, 'response' => $response, 'updated_at' => now()]);

        if ($saved !== 1 && $atomic) {
            throw new IdempotencyClaimLost;
        }
    }

    /**
     * Free a key whose work did not happen. A claim that already holds a
     * result is kept: its work was saved, whatever failed after it. A claim
     * that has since been taken over is not this request's to free.
     */
    private function release(int $id, string $token): void
    {
        DB::table('intake_submissions')->where('id', $id)->whereNull('status')->where('updated_at', $token)->delete();
    }

    /**
     * A money request that came without a key, while keys are still optional:
     * it runs unprotected, and this records which entry point is still called
     * that way. Only the entry point and the clinic are logged — never the
     * amount, the patient or anything the request carried.
     */
    public function withoutKey(Clinic $clinic, string $entryPoint): void
    {
        Log::warning('Request without an idempotency key: it is not protected against a repeat.', [
            'entry_point' => $entryPoint,
            'clinic_id' => $clinic->id,
        ]);
    }

    /** An action longer than its column would be cut short or refused by the database. */
    private function assertAction(string $action): void
    {
        if (mb_strlen($action) > self::ACTION_LENGTH) {
            throw new LogicException("Request action \"{$action}\" is longer than ".self::ACTION_LENGTH.' characters.');
        }
    }

    private function replayRedirect(?object $row, User $user, string $action, string $replayed): RedirectResponse
    {
        if (! $row || (int) $row->user_id !== $user->id || $row->action !== $action) {
            return back()->withInput()->withErrors(['idempotency_key' => 'This form was already submitted. Reload the page and start again.']);
        }
        if ($row->status === null) {
            return back()->withInput()->withErrors(['idempotency_key' => 'This is still being saved. Wait a moment.']);
        }

        $target = json_decode((string) $row->response, true)['redirect'] ?? null;

        return redirect()->to(is_string($target) ? $target : route('clinic.patients.index'))
            ->with('success', $replayed);
    }

    private function find(Clinic $clinic, string $key): ?object
    {
        return DB::table('intake_submissions')->where('clinic_id', $clinic->id)->where('idempotency_key', $key)->first();
    }

    private function replay(?object $row, User $user, string $action): JsonResponse
    {
        if (! $row || (int) $row->user_id !== $user->id || $row->action !== $action) {
            return response()->json(['message' => 'This request was already used. Close the dialog and start again.'], 409);
        }
        if ($row->status === null) {
            return response()->json(['message' => 'This is still being saved. Wait a moment.'], 409);
        }

        return response()->json([...json_decode((string) $row->response, true), 'replayed' => true], (int) $row->status);
    }
}
