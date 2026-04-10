<?php

namespace App\Http\Controllers;

use App\Models\SuratMasuk;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class SuratMasukController extends Controller
{
    public function index()
    {
        $suratMasuks = SuratMasuk::where('user_id', auth()->id())->latest()->paginate(10);
        return view('surat-masuk.index', compact('suratMasuks'));
    }

    public function create()
    {
        return view('surat-masuk.create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'nomor' => 'required|string|max:255',
            'pengirim' => 'required|string|max:255',
            'perihal' => 'required|string',
            'tujuan' => 'required|string|max:255',
            'keterangan' => 'nullable|string',
            'tanggal_masuk' => 'required|date',
            'file' => 'nullable|file|mimes:pdf,doc,docx|max:2048'
        ]);

        // Hapus key 'file' dari validated agar tidak ikut mass-assign
        unset($validated['file']);

        // Upload file
        if ($request->hasFile('file')) {
            $path = $this->uploadFile($request->file('file'), 'surat-masuk');
            if ($path) {
                $validated['file_path'] = $path;
            }
        }

        $validated['user_id'] = auth()->id();

        SuratMasuk::create($validated);

        return redirect()->route('surat-masuk.index')
            ->with('success', 'Surat masuk berhasil ditambahkan');
    }

    public function show($id)
    {
        $suratMasuk = SuratMasuk::findOrFail($id);
        return view('surat-masuk.show', compact('suratMasuk'));
    }

    public function edit($id)
    {
        $suratMasuk = SuratMasuk::findOrFail($id);
        return view('surat-masuk.edit', compact('suratMasuk'));
    }

    public function update(Request $request, $id)
    {
        $validated = $request->validate([
            'nomor' => 'required|string|max:255',
            'pengirim' => 'required|string|max:255',
            'perihal' => 'required|string',
            'tujuan' => 'required|string|max:255',
            'keterangan' => 'nullable|string',
            'tanggal_masuk' => 'required|date',
            'file' => 'nullable|file|mimes:pdf,doc,docx|max:2048'
        ]);

        // Hapus key 'file' dari validated
        unset($validated['file']);

        $suratMasuk = SuratMasuk::findOrFail($id);

        // Upload file baru dan hapus yang lama
        if ($request->hasFile('file')) {
            // Hapus file lama
            if ($suratMasuk->file_path) {
                $this->deleteFile($suratMasuk->file_path);
            }

            $path = $this->uploadFile($request->file('file'), 'surat-masuk');
            if ($path) {
                $validated['file_path'] = $path;
            }
        }

        $suratMasuk->update($validated);

        return redirect()->route('surat-masuk.index')
            ->with('success', 'Surat masuk berhasil diupdate');
    }

    public function destroy($id)
    {
        $suratMasuk = SuratMasuk::findOrFail($id);

        // Hapus file jika ada
        if ($suratMasuk->file_path) {
            $this->deleteFile($suratMasuk->file_path);
        }

        $suratMasuk->delete();

        return redirect()->route('surat-masuk.index')
            ->with('success', 'Surat masuk berhasil dihapus');
    }

    /**
     * Upload file ke Supabase Storage, fallback ke local disk
     */
    private function uploadFile($file, string $folder): ?string
    {
        // Coba upload ke Supabase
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

        // Fallback ke local public disk
        try {
            $path = $file->store($folder, 'public');
            if ($path !== false) {
                return 'local:' . $path; // prefix 'local:' agar bisa dibedakan saat generate URL
            }
        } catch (\Exception $e) {
            Log::error('Local upload juga gagal: ' . $e->getMessage());
        }

        return null;
    }

    /**
     * Hapus file dari storage yang sesuai
     */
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

    /**
     * Generate URL publik untuk file
     */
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
