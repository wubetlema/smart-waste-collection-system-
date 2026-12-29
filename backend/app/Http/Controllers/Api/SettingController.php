<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\SystemSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SettingController extends Controller
{
    private const DEFAULTS = [
        'system_name' => 'SmartWaste Kombolcha',
        'admin_email' => 'admin@smartwaste.et',
        'city' => 'Kombolcha, Amhara, Ethiopia',
    ];

    public function index(): JsonResponse
    {
        return response()->json(['data' => $this->settings()]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'system_name' => ['sometimes', 'required', 'string', 'max:120'],
            'admin_email' => ['sometimes', 'required', 'email', 'max:255'],
            'city' => ['sometimes', 'required', 'string', 'max:150'],
        ]);

        foreach ($data as $key => $value) {
            $storedValue = is_bool($value) ? ($value ? '1' : '0') : $value;
            $oldValue = SystemSetting::where('key', $key)->value('value');
            $setting = SystemSetting::updateOrCreate(['key' => $key], ['value' => $storedValue]);
            AuditLog::record('setting.updated', $setting, "Updated system setting {$key}.",
                ['value' => $oldValue], ['value' => $setting->value]);
        }

        return response()->json(['message' => 'Settings saved.', 'data' => $this->settings()]);
    }

    private function settings(): array
    {
        $stored = SystemSetting::query()->pluck('value', 'key')->all();
        $result = array_replace(self::DEFAULTS, $stored);

        return $result;
    }
}
