<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\SuratKeluar;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class SuratKeluarController extends Controller
{
    public function index()
    {
        $suratKeluar = SuratKeluar::where('user_id', auth()->id())
            ->latest()
            ->get();
            // Manipulasi data untuk tab arus
        $groupNomor = $suratKeluar->groupBy('nomor');
        $arusSurat = collect();
        foreach ($groupNomor as $nomor => $items) {
            $count = $items->count();
            $first = $items->first();
            $nomorDisplay = $count > 1 ? preg_replace('/^(\d+)/', '$1(' . $count . ')', $nomor) : $nomor;
            $perihal = $items->pluck('perihal')->unique()->implode(', ');
            $tujuan = $items->pluck('tujuan')->unique()->implode(', ');
            $keterangan = $items->pluck('keterangan')->unique()->implode(', ');
            $arusSurat->push((object) [
                'nomor' => $nomorDisplay,
                'tanggal_surat' => $first->tanggal_surat,
                'tanggal_keluar' => $first->tanggal_keluar,
                'perihal' => $perihal,
                'tujuan' => $tujuan,
                'keterangan' => $keterangan,
                'progja' => $first->progja,
                'id' => $first->id,
            ]);
        }

        // Untuk tab daftar tetap pakai paginate
        $suratKeluarPaginate = SuratKeluar::where('user_id', auth()->id())
            ->latest()
            ->paginate(10);

        return view('surat-keluar.index', [
            'suratKeluar' => $suratKeluarPaginate,
            'arusSurat' => $arusSurat,
        ]);
    }

    public function create()
    {
        return view('surat-keluar.create');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'nomor' => 'required|string|max:255',
            'progja' => 'required|string|max:255',
            'tanggal_surat' => 'required|date',
            'tanggal_keluar' => 'required|date',
            'perihal' => 'required|string|max:255',
            'tujuan' => 'required|string|max:255',
            'keterangan' => 'required|string|max:500',
            'file' => 'nullable|file|mimes:pdf,doc,docx|max:2048',
        ]);

        unset($data['file']);

        if ($request->hasFile('file')) {
            $path = $this->uploadFile($request->file('file'), 'surat_keluar');
            if ($path) {
                $data['file_path'] = $path;
            }
        }

        $data['user_id'] = auth()->id();

        SuratKeluar::create($data);

        return redirect()->route('surat-keluar.index')->with('success', 'Surat keluar dibuat.');
    }

    public function show(SuratKeluar $surat)
    {
        if ($surat->user_id !== auth()->id() && !auth()->user()->isAdmin()) {
            abort(403, 'Anda tidak berhak melihat surat ini.');
        }

        return view('surat-keluar.show', ['suratKeluar' => $surat]);
    }

    public function edit(SuratKeluar $surat)
    {
        return view('surat-keluar.edit', compact('surat'));
    }

    public function update(Request $request, SuratKeluar $surat)
    {
        $data = $request->validate([
            'nomor' => 'required|string|max:255',
            'progja' => 'nullable|string|max:255',
            'tanggal_surat' => 'nullable|date',
            'tanggal_keluar' => 'nullable|date',
            'perihal' => 'nullable|string|max:500',
            'tujuan' => 'nullable|string|max:255',
            'keterangan' => 'nullable|string',
            'file' => 'nullable|file|mimes:pdf,doc,docx|max:2048',
        ]);

        unset($data['file']);

        if ($request->hasFile('file')) {
            if ($surat->file_path) {
                $this->deleteFile($surat->file_path);
            }
            $path = $this->uploadFile($request->file('file'), 'surat_keluar');
            if ($path) {
                $data['file_path'] = $path;
            }
        }

        $surat->update($data);

        return redirect()->route('surat-keluar.index')->with('success', 'Surat keluar diperbarui.');
    }

    public function destroy($id)
    {
        $suratKeluar = SuratKeluar::findOrFail($id);

        if ($suratKeluar->file_path) {
            $this->deleteFile($suratKeluar->file_path);
        }

        $suratKeluar->delete();

        return redirect()->route('surat-keluar.index')
            ->with('success', 'Surat keluar berhasil dihapus.');
    }

    private function uploadFile($file, string $folder): ?string
    {
        try {
            $path = $file->store($folder, 'supabase');
            if ($path !== false) {
                return $path;
            }
        } catch (\Throwable $e) {
            // DEBUGGING: Tulis error asli ke file untuk dibaca agent
            file_put_contents(public_path('supabase_debug.txt'), 'ERROR TANGGAL ' . now() . ': ' . get_class($e) . ' - ' . $e->getMessage() . "\n" . $e->getTraceAsString());
            Log::warning('Supabase upload gagal, mencoba local disk: ' . $e->getMessage());
        }

        try {
            $path = $file->store($folder, 'public');
            if ($path !== false) {
                return 'local:' . $path;
            }
        } catch (\Exception $e) {
            Log::error('Local upload juga gagal: ' . $e->getMessage());
        }

        return null;
    }

    private function deleteFile(string $filePath): void
    {
        try {
            if (str_starts_with($filePath, 'local:')) {
                $realPath = substr($filePath, 6);
                Storage::disk('public')->delete($realPath);
            } else {
                Storage::disk('supabase')->delete($filePath);
            }
        } catch (\Exception $e) {
            Log::warning('Gagal hapus file: ' . $e->getMessage());
        }
    }

    public static function getFileUrl(string $filePath): string
    {
        if (str_starts_with($filePath, 'local:')) {
            $realPath = substr($filePath, 6);
            return route('local.fallback', ['path' => $realPath]);
        }

        // Backward compatibility for old local files
        if (Storage::disk('public')->exists($filePath)) {
            return route('local.fallback', ['path' => $filePath]);
        }

        return Storage::disk('supabase')->url($filePath);
    }
}
