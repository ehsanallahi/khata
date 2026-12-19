<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Attachments\DeleteAttachment;
use App\Actions\Attachments\StoreAttachment;
use App\Http\Controllers\Controller;
use App\Http\Requests\Attachments\AttachmentRequest;
use App\Http\Resources\AttachmentResource;
use App\Models\Attachment;
use App\Models\Bill;
use App\Models\Expense;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Receipts on bills and expenses (FR-4.3). Files are served only through
 * downloadFile, which needs a valid signature *and* a session of the owning
 * tenant (§6).
 */
final class AttachmentController extends Controller
{
    public function storeForBill(AttachmentRequest $request, Bill $bill, StoreAttachment $store): JsonResponse
    {
        Gate::authorize('post', $bill);

        return (new AttachmentResource($store->execute($bill, $this->file($request))))->response()->setStatusCode(201);
    }

    public function storeForExpense(AttachmentRequest $request, Expense $expense, StoreAttachment $store): JsonResponse
    {
        Gate::authorize('post', $expense);

        return (new AttachmentResource($store->execute($expense, $this->file($request))))->response()->setStatusCode(201);
    }

    public function destroy(Attachment $attachment, DeleteAttachment $delete): Response
    {
        Gate::authorize('delete', $attachment);

        $delete->execute($attachment);

        return response()->noContent();
    }

    public function download(Attachment $attachment): StreamedResponse
    {
        Gate::authorize('view', $attachment);

        $disk = Storage::disk($attachment->disk);
        abort_unless($disk->exists($attachment->path), 404);

        // Images and PDFs display inline (the thumbnail); nothing else is stored.
        return $disk->response($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function file(AttachmentRequest $request): UploadedFile
    {
        $file = $request->file('file');

        abort_unless($file instanceof UploadedFile, 422);

        return $file;
    }
}
