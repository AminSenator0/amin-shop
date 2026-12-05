<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\EnamadSettingRequest;
use App\Models\EnamadSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class EnamadSettingController extends Controller
{
    public function edit(): View
    {
        return view('admin.enamad-settings.edit', [
            'enamad' => EnamadSetting::current(),
        ]);
    }

    public function update(EnamadSettingRequest $request): RedirectResponse
    {
        $setting = EnamadSetting::query()->first() ?? new EnamadSetting();

        $setting->fill([
            'code' => $request->cleanCode(),
            'is_active' => $request->boolean('is_active'),
        ])->save();

        Cache::forget('enamad_setting');

        return redirect()
            ->route('admin.enamad.edit')
            ->with('success', 'تنظیمات اینماد ذخیره شد.');
    }
}