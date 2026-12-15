<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Wilayah;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WilayahController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => Wilayah::orderBy('nama_wilayah')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'nama_wilayah' => ['required', 'string', 'max:120'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'radius_meter' => ['nullable', 'integer', 'min:50', 'max:50000'],
        ]);

        $wilayah = Wilayah::create([
            'nama_wilayah' => $validated['nama_wilayah'],
            'latitude' => $validated['latitude'],
            'longitude' => $validated['longitude'],
            'radius_meter' => $validated['radius_meter'] ?? 500,
        ]);

        return response()->json(['message' => 'Wilayah berhasil ditambahkan.', 'data' => $wilayah], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $wilayah = Wilayah::findOrFail($id);
        $validated = $request->validate([
            'nama_wilayah' => ['sometimes', 'required', 'string', 'max:120'],
            'latitude' => ['sometimes', 'required', 'numeric', 'between:-90,90'],
            'longitude' => ['sometimes', 'required', 'numeric', 'between:-180,180'],
            'radius_meter' => ['sometimes', 'required', 'integer', 'min:50', 'max:50000'],
        ]);

        $wilayah->update($validated);

        return response()->json(['message' => 'Wilayah berhasil diperbarui.', 'data' => $wilayah]);
    }

    public function destroy(int $id): JsonResponse
    {
        $wilayah = Wilayah::findOrFail($id);
        if ($wilayah->pelanggan()->exists() || $wilayah->jadwalKerja()->exists()) {
            return response()->json(['message' => 'Wilayah masih terkait dengan pelanggan atau jadwal kerja.'], 422);
        }
        $wilayah->delete();

        return response()->json(['message' => 'Wilayah berhasil dihapus.']);
    }
}
