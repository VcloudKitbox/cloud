<?php

namespace App\Http\Controllers;

use App\Models\Contract;
use App\Models\ContractDocument;
use App\Services\Activity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class DocumentController extends Controller
{
    public function store(Request $r, Contract $contract)
    {
        $r->validate(['files' => 'required|array|max:10', 'files.*' => 'file|max:20480|mimes:pdf,png,jpg,jpeg,webp,doc,docx,xls,xlsx'], ['files.*.mimes' => 'Upload PDF, image, Word or Excel files.']);
        foreach ($r->file('files') as $f) {
            $path = $f->store('contracts/' . $contract->id, 'local');
            $doc = $contract->documents()->create(['name' => $f->getClientOriginalName(), 'path' => $path, 'mime' => $f->getMimeType(), 'size' => $f->getSize(),
                'customer_visible' => $r->boolean('customer_visible'), 'uploaded_by' => $r->user()->id]);
            Activity::log('uploaded ' . $doc->name, $contract);
        }
        return back()->with('ok', count($r->file('files')) . ' document(s) uploaded.');
    }

    public function show(ContractDocument $document) { return self::stream($document); }

    public static function stream(ContractDocument $document)
    {
        abort_unless(Storage::disk('local')->exists($document->path), 404);
        return response(Storage::disk('local')->get($document->path), 200, [
            'Content-Type' => $document->mime ?: 'application/octet-stream',
            'Content-Disposition' => download_disposition($document->name, $document->previewable() && request()->boolean('inline', true)),
            'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'; sandbox",
        ]);
    }

    public function destroy(ContractDocument $document)
    {
        Storage::disk('local')->delete($document->path);
        Activity::log('deleted document ' . $document->name, $document->contract);
        $document->delete();
        return back()->with('ok', 'Document deleted.');
    }
}
