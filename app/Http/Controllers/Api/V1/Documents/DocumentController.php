<?php

namespace App\Http\Controllers\Api\V1\Documents;

use App\Domain\Storage\StorageBackendManager;
use App\Domain\Storage\StoreDocument;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\DocumentResource;
use App\Models\Document;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentController extends Controller
{
    /**
     * Attach an uploaded file to any record (polymorphic, via morph key).
     */
    public function store(Request $request, StoreDocument $storeDocument): JsonResponse
    {
        $data = $request->validate([
            'documentable_type' => ['required', 'string'],
            'documentable_id' => ['required', 'integer'],
            'file' => ['required', 'file', 'max:20480'],
        ]);

        $class = Relation::getMorphedModel($data['documentable_type']);
        if (! $class) {
            throw ValidationException::withMessages(['documentable_type' => ['Unknown record type.']]);
        }
        $record = $class::findOrFail($data['documentable_id']);

        $file = $request->file('file');
        $document = $storeDocument->handle(
            documentable: $record,
            contents: $file->get(),
            originalName: $file->getClientOriginalName(),
            mimeType: $file->getClientMimeType(),
            entityId: $record->entity_id ?? null,
            userId: $request->user()->id,
        );

        return (new DocumentResource($document))->response()->setStatusCode(201);
    }

    public function download(Document $document, StorageBackendManager $backends): StreamedResponse
    {
        $disk = $backends->diskForConfigId($document->storage_backend_config_id);

        abort_unless($disk->exists($document->path), 404);

        return response()->streamDownload(
            fn () => print ($disk->get($document->path)),
            $document->original_name,
            ['Content-Type' => $document->mime_type ?? 'application/octet-stream'],
        );
    }
}
