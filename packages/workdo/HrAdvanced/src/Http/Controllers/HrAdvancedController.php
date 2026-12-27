<?php

namespace Workdo\HrAdvanced\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Workdo\Hrm\Models\Employee;
use Workdo\HrAdvanced\Models\HrDocumentType;
use Workdo\HrAdvanced\Models\HrEstablishment;
use Workdo\HrAdvanced\Models\HrMaster;
use Workdo\HrAdvanced\Services\AuditLogger;
use Workdo\HrAdvanced\Services\Documents\WatermarkException;
use Workdo\HrAdvanced\Services\Documents\ScanVault;
use Workdo\HrAdvanced\Services\Documents\ScanVaultException;
use Workdo\HrAdvanced\Services\Documents\WatermarkService;
use Workdo\HrAdvanced\Services\EstablishmentScope;
use Illuminate\Support\Facades\Storage;
use Workdo\HrAdvanced\Services\SensitiveDataMasker;

/**
 * Shared helpers for every HR Advanced controller.
 * Rules: tenant key is creatorId(); every browser id is looked up with created_by = company (404 otherwise);
 * a user limited to establishments (hra_user_establishments) only reaches employees of those establishments.
 */
abstract class HrAdvancedController extends Controller
{
    protected function cid(): int
    {
        return (int) creatorId();
    }

    protected function can(string $permission): bool
    {
        return Auth::user()->can($permission);
    }

    protected function denied()
    {
        return back()->with('error', __('Permission denied'));
    }

    /** True when this user is limited to some establishments. */
    protected function restricted(): bool
    {
        return EstablishmentScope::allowedIds(Auth::user(), $this->cid()) !== null;
    }

    protected function canSeeSensitive(): bool
    {
        return SensitiveDataMasker::canView(Auth::user());
    }

    /** Hrm employees of this company the user may reach (establishment scope applied). */
    protected function employeesQuery(): Builder
    {
        $query = Employee::query()->where('employees.created_by', $this->cid());
        EstablishmentScope::applyToEmployees($query, Auth::user(), $this->cid());

        return $query;
    }

    protected function employee(int|string $id): Employee
    {
        return $this->employeesQuery()->where('employees.id', (int) $id)->firstOrFail();
    }

    /** Looks an establishment up in this company and for this user's scope. */
    protected function establishmentOrFail(int|string $id): HrEstablishment
    {
        $establishment = HrEstablishment::forCompany($this->cid())->findOrFail((int) $id);
        abort_unless(EstablishmentScope::allows(Auth::user(), $this->cid(), $establishment->id), 404);

        return $establishment;
    }

    protected function paginationSize(int $default = 15): int
    {
        return max(5, min(100, (int) request('per_page', $default)));
    }

    /** Only whitelisted sort columns reach orderBy. */
    protected function sortBy(array $allowed, string $default): array
    {
        $sort = request('sort');
        $direction = strtolower((string) request('direction', 'asc')) === 'desc' ? 'desc' : 'asc';

        return [in_array($sort, $allowed, true) ? $sort : $default, in_array($sort, $allowed, true) ? $direction : 'asc'];
    }

    /** {id, name_en, name_ar} lists for dropdowns, all from this company. */
    protected function masterOptions(?array $types = null): array
    {
        $rows = HrMaster::forCompany($this->cid())->where('is_active', true)
            ->when($types, fn ($q) => $q->whereIn('type', $types))
            ->orderBy('name_en')->get(['id', 'type', 'name_en', 'name_ar', 'establishment_id']);

        $grouped = [];
        foreach (HrMaster::TYPES as $type) {
            $grouped[$type] = [];
        }
        foreach ($rows as $row) {
            $grouped[$row->type][] = $row->only(['id', 'name_en', 'name_ar', 'establishment_id']);
        }

        return $grouped;
    }

    protected function establishmentOptions(): array
    {
        $query = HrEstablishment::forCompany($this->cid())->where('is_active', true)->orderBy('name_en');
        EstablishmentScope::apply($query, Auth::user(), $this->cid(), 'hra_establishments.id');

        return $query->get(['id', 'name_en', 'name_ar'])->all();
    }

    protected function documentTypeOptions(bool $activeOnly = true): array
    {
        return HrDocumentType::forCompany($this->cid())
            ->when($activeOnly, fn ($q) => $q->where('is_active', true))
            ->orderBy('name_en')
            ->get(['id', 'code', 'name_en', 'name_ar', 'requires_number', 'is_core', 'alert_days', 'is_active'])->all();
    }

    /** Safe download/display name: no path parts or control characters. */
    protected function safeFileName(?string $name): string
    {
        $name = basename(str_replace('\\', '/', (string) $name));
        $name = preg_replace('/[^\p{L}\p{N}._ -]+/u', '_', $name) ?: 'file';

        return mb_substr($name, 0, 150);
    }

    /**
     * Streams a stored scan or attachment to the signed-in user, watermarked with the user name, time and a reference.
     * Nothing is stored or cached; the stored file is untouched. A file that cannot be watermarked (other type, too big, unreadable)
     * is sent as the original only to users with download-hra-original-scans. Every download is written to the audit log.
     */
    protected function scanDownload(string $storedPath, ?string $downloadName, string $reference, string $auditType, int $auditId, ?int $employeeId)
    {
        $vault = app(ScanVault::class);
        abort_unless($vault->exists($storedPath), 404);
        $headers = ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store'];
        $name = $this->safeFileName($downloadName ?: basename($storedPath));
        $user = Auth::user();
        $company = \App\Models\User::where('id', $this->cid())->value('name');
        $text = WatermarkService::stampText((string) $user->name, trim(($company ? $company . ' / ' : '') . $reference));

        try {
            $result = $vault->withPlainFile($storedPath, fn (string $plain) => app(WatermarkService::class)->stamp($plain, $text));
        } catch (ScanVaultException $e) {
            return back()->with('error', $e->getMessage());
        } catch (WatermarkException $e) {
            if (!$this->can('download-hra-original-scans')) {
                return back()->with('error', $e->getMessage() . ' ' . __('Ask a user with permission to download the original.'));
            }
            AuditLogger::record($auditType, $auditId, $this->cid(), $employeeId, ['download' => [null, 'downloaded (original, not watermarked) by ' . $user->name]]);

            try {
                $original = $vault->get($storedPath);
            } catch (ScanVaultException $e) {
                return back()->with('error', $e->getMessage());
            }

            return response()->streamDownload(function () use ($original) {
                echo $original;
            }, $name, $headers + ['Content-Type' => (new \finfo(FILEINFO_MIME_TYPE))->buffer($original) ?: 'application/octet-stream', 'Content-Length' => (string) strlen($original)]);
        }
        AuditLogger::record($auditType, $auditId, $this->cid(), $employeeId, ['download' => [null, 'downloaded (watermarked) by ' . $user->name]]);
        if ($result['extension'] !== strtolower(pathinfo($name, PATHINFO_EXTENSION))) {
            $name = pathinfo($name, PATHINFO_FILENAME) . '.' . $result['extension'];
        }

        return response($result['content'], 200, $headers + [
            'Content-Type' => $result['mime'],
            'Content-Length' => (string) strlen($result['content']),
            'Content-Disposition' => \Symfony\Component\HttpFoundation\HeaderUtils::makeDisposition('attachment', $name, preg_replace('/[^\x20-\x7e]/', '_', $name)),
        ]);
    }
}
