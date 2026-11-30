<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\PlatformSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Illuminate\Validation\ValidationException;

class PlatformSettingController extends Controller
{
    public function index(): View
    {
        return view('admin.settings.index', [
            'settings' => PlatformSetting::query()
                ->orderBy('group_name')
                ->orderBy('setting_key')
                ->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'setting_key' => ['required', 'string', 'max:120', 'regex:/^[a-z][a-z0-9_.-]*$/', 'unique:platform_settings,setting_key'],
            'group_name' => ['required', 'alpha_dash', 'max:60'],
            'value_type' => ['required', 'in:string,integer,boolean,json'],
            'setting_value' => ['nullable', 'string', 'max:10000'],
        ]);

        $value = $this->parseValue($data['value_type'], $data['setting_value'] ?? '');

        DB::transaction(function () use ($request, $data, $value): void {
            $setting = PlatformSetting::create([
                'setting_key' => $data['setting_key'],
                'group_name' => Str::lower($data['group_name']),
                'setting_value' => ['value' => $value],
                'value_type' => $data['value_type'],
                'is_public' => false,
            ]);

            AuditLog::create([
                'actor_user_id' => $request->user()->id,
                'action' => 'platform_setting.created',
                'subject_type' => PlatformSetting::class,
                'subject_id' => $setting->id,
                'metadata' => ['setting_key' => $setting->setting_key],
                'ip_address' => $request->ip(),
                'created_at' => now(),
            ]);
        });

        return back()->with('status', 'Setting created. It is private by default.');
    }

    public function update(Request $request, PlatformSetting $setting): RedirectResponse
    {
        $data = $request->validate([
            'group_name' => ['required', 'alpha_dash', 'max:60'],
            'value_type' => ['required', 'in:string,integer,boolean,json'],
            'setting_value' => ['nullable', 'string', 'max:10000'],
        ]);

        $value = $this->parseValue($data['value_type'], $data['setting_value'] ?? '');

        DB::transaction(function () use ($request, $setting, $data, $value): void {
            $setting->update([
                'group_name' => Str::lower($data['group_name']),
                'value_type' => $data['value_type'],
                'setting_value' => ['value' => $value],
            ]);

            AuditLog::create([
                'actor_user_id' => $request->user()->id,
                'action' => 'platform_setting.updated',
                'subject_type' => PlatformSetting::class,
                'subject_id' => $setting->id,
                'metadata' => ['setting_key' => $setting->setting_key],
                'ip_address' => $request->ip(),
                'created_at' => now(),
            ]);
        });

        return back()->with('status', 'Setting updated and recorded in the audit log.');
    }

    private function parseValue(string $type, string $raw): mixed
    {
        return match ($type) {
            'string' => $raw,
            'integer' => $this->parseInteger($raw),
            'boolean' => filter_var($raw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)
                ?? throw ValidationException::withMessages(['setting_value' => 'Enter true or false.']),
            'json' => $this->parseJson($raw),
            default => throw ValidationException::withMessages(['value_type' => 'Unsupported value type.']),
        };
    }

    private function parseInteger(string $raw): int
    {
        if (!preg_match('/^-?\d{1,15}$/', $raw)) {
            throw ValidationException::withMessages(['setting_value' => 'Enter a valid integer.']);
        }

        return (int) $raw;
    }

    private function parseJson(string $raw): mixed
    {
        try {
            return json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw ValidationException::withMessages(['setting_value' => 'Enter valid JSON.']);
        }
    }
}
