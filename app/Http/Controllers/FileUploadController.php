<?php
namespace App\Http\Controllers;

use App\Http\Requests\UploadFileRequest;
use App\Jobs\ProcessCsvFileJob;
use App\Models\FileUpload;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class FileUploadController extends Controller
{
    public function upload(UploadFileRequest $request)
    {
        $file = $request->file('file');
        $path = $file->store('uploads', 'public');

        $fileHash = hash_file('sha256', $file->getPathname());

        $upload = FileUpload::firstOrCreate(
            ['file_hash' => $fileHash],
            [
                'file_name' => $file->hashName(),
                'original_name' => $file->getClientOriginalName(),
                'file_path' => $path,
                'status' => 'pending',
                'created_at' => now(),
                'updated_at' => now()

            ]
        );

        ProcessCsvFileJob::dispatch($upload->id);

        return response()->json([
            'message' => 'File uploaded successfully',
            'upload_id' => $upload->id,
            'status' => $upload->status,
            'file_name' => $upload->original_name,
            'created_at' => $upload->created_at->toIso8601String()
        ], 201);
    }

    public function index()
    {

        $uploads = FileUpload::orderBy('created_at', 'desc')->get();

        return response()->json($uploads);
    }

    public function show($id)
    {
        $upload = FileUpload::findOrFail($id);
        return response()->json($upload);
    }
}
