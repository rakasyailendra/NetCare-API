<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Shift;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShiftController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => Shift::orderBy('jam_mulai')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'nama_shift' => ['required', 'string', 'max:100'],
            'jam_mulai' => ['required', 'date_format:H:i'],
            'jam_selesai' => ['required', 'date_format:H:i'],
        ]);

        $shift = Shift::create([
            'nama_shift' => $validated['nama_shift'],
            'jam_mulai' => $validated['jam_mulai'] . ':00',
            'jam_selesai' => $validated['jam_selesai'] . ':00',
        ]);

        return response()->json(['message' => 'Shift berhasil ditambahkan.', 'data' => $shift], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $shift = Shift::findOrFail($id);
        $validated = $request->validate([
            'nama_shift' => ['sometimes', 'required', 'string', 'max:100'],
            'jam_mulai' => ['sometimes', 'required', 'date_format:H:i'],
            'jam_selesai' => ['sometimes', 'required', 'date_format:H:i'],
        ]);

        if (isset($validated['jam_mulai']) && strlen($validated['jam_mulai']) === 5) {
            $validated['jam_mulai'] .= ':00';
        }
        if (isset($validated['jam_selesai']) && strlen($validated['jam_selesai']) === 5) {
            $validated['jam_selesai'] .= ':00';
        }

        $shift->update($validated);

        return response()->json(['message' => 'Shift berhasil diperbarui.', 'data' => $shift]);
    }

    public function destroy(int $id): JsonResponse
    {
        $shift = Shift::findOrFail($id);
        if ($shift->jadwalKerja()->exists()) {
            return response()->json(['message' => 'Shift sedang digunakan pada jadwal kerja dan tidak dapat dihapus.'], 422);
        }
        $shift->delete();

        return response()->json(['message' => 'Shift berhasil dihapus.']);
    }
}
