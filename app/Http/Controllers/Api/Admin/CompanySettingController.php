<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CompanySettingRequest;
use App\Http\Resources\Admin\CompanySettingResource;
use App\Models\CompanySetting;

class CompanySettingController extends Controller
{
    /**
     * Ambil pengaturan perusahaan tunggal (baris id=1).
     *
     * Mengembalikan 200 dengan data pengaturan, atau 404 bila belum diatur.
     */
    public function show(): CompanySettingResource
    {
        $setting = CompanySetting::query()->find(1);

        if (! $setting) {
            abort(404, 'Pengaturan perusahaan belum diatur.');
        }

        return new CompanySettingResource($setting);
    }

    /**
     * Simpan pengaturan perusahaan tunggal (baris id=1, upsert).
     *
     * Mengembalikan 200 dengan data pengaturan terbaru, atau 422 bila validasi gagal.
     */
    public function update(CompanySettingRequest $request): CompanySettingResource
    {
        $setting = CompanySetting::query()->firstOrNew(['id' => 1]);
        $setting->fill($request->validated());
        $setting->id = 1;
        $setting->save();

        // PUT bersifat upsert; selalu kembalikan 200 meski baris baru dibuat.
        $setting->wasRecentlyCreated = false;

        return new CompanySettingResource($setting);
    }
}
