<?php

namespace Workdo\HrAdvanced\Services\Forms;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Workdo\HrAdvanced\Models\HrFormRequest;
use Workdo\HrAdvanced\Models\HrSignature;
use Workdo\HrAdvanced\Models\HrUserSignature;

/**
 * Signature images and signature evidence.
 *
 * A signature is either drawn on screen (PNG data URL) or the signer's stored image. Images are verified with getimagesizefromstring
 * (PNG or JPEG only, at most 300 KB, at most 2000 x 1000 px), kept on the private disk, and hashed (sha256). Each signature also stores
 * the sha256 of the section data at the moment of signing, the signer's name, the role (the approval step name), time, IP and device.
 * A signed section locks: FormRequestService refuses edits while an un-voided signature exists for it.
 */
class SignatureService
{
    public const MAX_BYTES = 307200;
    public const DISK = 'local';

    /**
     * Decodes a signature coming from the browser. Only PNG/JPEG images that really are images are accepted.
     * @return array{0: string, 1: string} [binary, extension]
     */
    public function decodeImage(?string $input, string $field = 'signature_data'): array
    {
        $input = trim((string) $input);
        if ($input === '' || !preg_match('#^data:image/(png|jpe?g);base64,([A-Za-z0-9+/=\s]+)$#', $input, $m)) {
            throw ValidationException::withMessages([$field => __('Draw your signature first.')]);
        }
        // Reject oversize payloads before decoding (base64 is about 4/3 of the binary size).
        if (strlen($m[2]) > (int) (self::MAX_BYTES * 4 / 3) + 16) {
            throw ValidationException::withMessages([$field => __('The signature image is too large (300 KB at most).')]);
        }
        $binary = base64_decode(preg_replace('/\s+/', '', $m[2]), true);

        return $this->verify($binary === false ? '' : $binary, $field);
    }

    /** @return array{0: string, 1: string} */
    public function readUpload(UploadedFile $file, string $field = 'image'): array
    {
        if ($file->getSize() > self::MAX_BYTES) {
            throw ValidationException::withMessages([$field => __('The signature image is too large (300 KB at most).')]);
        }

        return $this->verify((string) file_get_contents($file->getRealPath()), $field);
    }

    /** @return array{0: string, 1: string} */
    private function verify(string $binary, string $field): array
    {
        if ($binary === '' || strlen($binary) > self::MAX_BYTES) {
            throw ValidationException::withMessages([$field => $binary === '' ? __('The signature image is not valid.') : __('The signature image is too large (300 KB at most).')]);
        }
        $info = @getimagesizefromstring($binary);
        if (!$info || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true) || $info[0] < 1 || $info[1] < 1 || $info[0] > 2000 || $info[1] > 1000) {
            throw ValidationException::withMessages([$field => __('The signature image is not valid (PNG or JPG, at most 2000 x 1000 pixels).')]);
        }

        return [$binary, $info[2] === IMAGETYPE_PNG ? 'png' : 'jpg'];
    }

    // ------------------------------------------------------------ the user's stored signature

    public function stored(User $user, int $companyId): ?HrUserSignature
    {
        return HrUserSignature::forCompany($companyId)->where('user_id', $user->id)->first();
    }

    public function storedBinary(HrUserSignature $signature): ?string
    {
        return Storage::disk(self::DISK)->exists($signature->image_path) ? app(\Workdo\HrAdvanced\Services\Documents\ScanVault::class)->get($signature->image_path) : null;
    }

    /** Saves (replaces) the user's stored signature from a drawn data URL or an uploaded file. */
    public function saveStored(User $user, int $companyId, ?string $dataUrl, ?UploadedFile $file): HrUserSignature
    {
        [$binary, $ext] = $file ? $this->readUpload($file) : $this->decodeImage($dataUrl);
        $path = 'hr-advanced/' . $companyId . '/signatures/user-' . $user->id . '-' . Str::random(16) . '.' . $ext;
        app(\Workdo\HrAdvanced\Services\Documents\ScanVault::class)->put($path, $binary);
        try {
            return DB::transaction(function () use ($user, $companyId, $path, $binary) {
                $row = HrUserSignature::forCompany($companyId)->where('user_id', $user->id)->lockForUpdate()->first();
                $old = $row?->image_path;
                if ($row) {
                    $row->forceFill(['image_path' => $path, 'sha256' => hash('sha256', $binary)])->save();
                } else {
                    $row = HrUserSignature::createForCompany($companyId, ['user_id' => $user->id, 'image_path' => $path, 'sha256' => hash('sha256', $binary)], $user->id);
                }
                if ($old && $old !== $path) {
                    Storage::disk(self::DISK)->delete($old);
                }

                return $row;
            });
        } catch (\Throwable $e) {
            Storage::disk(self::DISK)->delete($path);
            throw $e;
        }
    }

    public function deleteStored(User $user, int $companyId): void
    {
        DB::transaction(function () use ($user, $companyId) {
            $row = HrUserSignature::forCompany($companyId)->where('user_id', $user->id)->lockForUpdate()->first();
            if ($row) {
                Storage::disk(self::DISK)->delete($row->image_path);
                $row->delete();
            }
        });
    }

    // ------------------------------------------------------------ signing a form section

    /** Fails early (before anything is posted) when the signature input cannot be used. */
    public function assertUsable(User $signer, int $companyId, array $input): void
    {
        if (filter_var($input['use_stored_signature'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $stored = $this->stored($signer, $companyId);
            if (!$stored || $this->storedBinary($stored) === null) {
                throw ValidationException::withMessages(['signature_data' => __('You have no stored signature yet. Draw your signature or save one first.')]);
            }

            return;
        }
        $this->decodeImage($input['signature_data'] ?? null);
    }

    /**
     * Writes one signature for a section. Must run inside the caller's transaction. Returns the row and the stored path
     * (so the caller can delete the file if the transaction fails later).
     *
     * @param array $input signature_data? (data URL) or use_stored_signature? (bool)
     */
    public function sign(
        HrFormRequest $form,
        string $section,
        User $signer,
        string $role,
        array $input,
        array $sectionData,
        int $round,
        ?int $requestStepId = null,
        ?int $onBehalfOfUserId = null,
    ): HrSignature {
        $companyId = (int) $form->created_by;
        $useStored = filter_var($input['use_stored_signature'] ?? false, FILTER_VALIDATE_BOOLEAN);
        if ($useStored) {
            $stored = $this->stored($signer, $companyId);
            $binary = $stored ? $this->storedBinary($stored) : null;
            if (!$binary) {
                throw ValidationException::withMessages(['signature_data' => __('You have no stored signature yet. Draw your signature or save one first.')]);
            }
            [$binary, $ext] = $this->verify($binary, 'signature_data');
            $method = 'stored';
        } else {
            [$binary, $ext] = $this->decodeImage($input['signature_data'] ?? null);
            $method = 'drawn';
        }
        $path = 'hr-advanced/' . $companyId . '/forms/' . $form->id . '/sig-' . Str::slug($section) . '-r' . $round . '-' . Str::random(12) . '.' . $ext;
        app(\Workdo\HrAdvanced\Services\Documents\ScanVault::class)->put($path, $binary);
        $http = !app()->runningInConsole();

        return HrSignature::createForCompany($companyId, [
            'form_request_id' => $form->id, 'request_step_id' => $requestStepId, 'round' => $round, 'section' => $section,
            'signer_user_id' => $signer->id, 'signer_name' => mb_substr((string) $signer->name, 0, 150), 'signer_role' => mb_substr($role, 0, 150),
            'on_behalf_of_user_id' => $onBehalfOfUserId, 'method' => $method, 'image_path' => $path,
            'image_sha256' => hash('sha256', $binary), 'data_sha256' => $this->dataHash($sectionData),
            'ip' => $http ? mb_substr((string) request()->ip(), 0, 45) : null,
            'user_agent' => $http ? mb_substr((string) request()->userAgent(), 0, 255) : null,
            'signed_at' => now(),
        ], $signer->id);
    }

    /**
     * Hash of a section's values. The values are first passed through JSON the way the database stores them (a float such as 2500.0 is stored
     * and read back as 2500), so the hash taken when the section is signed equals the hash taken from the stored data later.
     */
    public function dataHash(array $sectionData): string
    {
        $stored = json_decode((string) json_encode($sectionData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), true);

        return hash('sha256', FormSchema::canonical(is_array($stored) ? $stored : []));
    }

    /**
     * Checks every active signature of the form against what is stored now: the hash of the signed section data and the hash of the
     * signature image. A mismatch means the data or the file changed after signing (database edit or file swap).
     *
     * @return array{ok: bool, broken: array<int, array{section: string, reason: string}>}
     */
    public function integrity(HrFormRequest $form): array
    {
        $broken = [];
        $data = $form->data ?? [];
        foreach (HrSignature::forCompany((int) $form->created_by)->active()->where('form_request_id', $form->id)->get() as $signature) {
            $section = (string) $signature->section;
            if (!hash_equals((string) $signature->data_sha256, $this->dataHash((array) ($data[$section] ?? [])))) {
                $broken[] = ['section' => $section, 'reason' => 'data'];
            }
            $binary = $this->binary($signature);
            if ($binary === null || !hash_equals((string) $signature->image_sha256, hash('sha256', $binary))) {
                $broken[] = ['section' => $section, 'reason' => 'image'];
            }
        }

        return ['ok' => $broken === [], 'broken' => $broken];
    }

    public function activeFor(HrFormRequest $form, string $section): ?HrSignature
    {
        return HrSignature::forCompany((int) $form->created_by)->active()->where('form_request_id', $form->id)->where('section', $section)->orderByDesc('id')->first();
    }

    public function isLocked(HrFormRequest $form, string $section): bool
    {
        return $this->activeFor($form, $section) !== null;
    }

    /** Voids every active signature of the form (a return unlocks all sections). Evidence rows stay; only voided_at is set. */
    public function voidAll(HrFormRequest $form): int
    {
        $count = 0;
        foreach (HrSignature::forCompany((int) $form->created_by)->active()->where('form_request_id', $form->id)->get() as $signature) {
            $signature->forceFill(['voided_at' => now()])->save();
            $count++;
        }

        return $count;
    }

    public function binary(HrSignature $signature): ?string
    {
        return Storage::disk(self::DISK)->exists($signature->image_path) ? app(\Workdo\HrAdvanced\Services\Documents\ScanVault::class)->get($signature->image_path) : null;
    }

    public function dataUri(HrSignature $signature): ?string
    {
        $binary = $this->binary($signature);
        if ($binary === null) {
            return null;
        }
        $info = @getimagesizefromstring($binary);

        return 'data:' . ($info['mime'] ?? 'image/png') . ';base64,' . base64_encode($binary);
    }
}
