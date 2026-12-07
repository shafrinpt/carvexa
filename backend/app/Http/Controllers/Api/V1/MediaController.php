<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\InsuranceClaim;
use App\Models\InsuranceEnquiry;
use App\Models\InsurancePolicy;
use App\Models\Media;
use App\Models\Vehicle;
use App\Policies\MediaPolicy;
use App\Services\AuditLogger;
use App\Services\CloudinaryService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class MediaController extends Controller
{
    /** owner_type => model class, for attaching customer documents to their own records */
    private const OWNERS = [
        'vehicle' => Vehicle::class,
        'insurance_policy' => InsurancePolicy::class,
        'insurance_enquiry' => InsuranceEnquiry::class,
        'insurance_claim' => InsuranceClaim::class,
    ];

    public function __construct(private CloudinaryService $cloudinary, private MediaPolicy $policy, private AuditLogger $audit) {}

    public function status(): JsonResponse
    {
        return response()->json(['data' => [
            'configured' => $this->cloudinary->isConfigured(),
            'private_uploads_enabled' => $this->cloudinary->privateUploadsEnabled(),
            'collections' => collect(config('carvexa.media_collections'))->map(fn ($c) => ['visibility' => $c['visibility'], 'mimes' => $c['mimes'], 'max_kb' => $c['max_kb']]),
        ]]);
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate(['collection' => ['required', 'string', 'in:'.implode(',', array_keys(config('carvexa.media_collections')))]]);
        $cfg = $this->cloudinary->collectionConfig($request->collection);
        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:'.implode(',', $cfg['mimes']), 'max:'.$cfg['max_kb']],
            'owner_type' => ['nullable', 'in:'.implode(',', array_keys(self::OWNERS))],
            'owner_id' => ['nullable', 'required_with:owner_type', 'integer'],
            'alt_text' => ['nullable', 'string', 'max:200'],
        ]);

        $user = $request->user();
        abort_unless($this->policy->upload($user, $request->collection), 403, 'You cannot upload to this collection.');
        $owner = $this->resolveOwner($data['owner_type'] ?? null, $data['owner_id'] ?? null, $user);

        $media = $this->cloudinary->upload($request->file('file'), $request->collection, $user, $owner, $data['alt_text'] ?? null);
        $this->audit->log('media.uploaded', $media, [], ['collection' => $media->collection, 'visibility' => $media->visibility]);

        return response()->json(['data' => $media], 201);
    }

    public function show(Request $request, Media $media): JsonResponse
    {
        abort_unless($this->policy->view($request->user(), $media), 404);

        return response()->json(['data' => $media]);
    }

    /** Streams the original file. Private files are fetched server-side; no Cloudinary URL reaches the client. */
    public function download(Request $request, Media $media): Response
    {
        $user = Auth::guard('sanctum')->user();
        abort_unless($this->policy->view($user, $media), 404);

        $file = $this->cloudinary->fetchOriginal($media);
        if ($media->isPrivate()) {
            $this->audit->log('media.private_downloaded', $media);
        }
        $disposition = $request->boolean('inline') ? 'inline' : 'attachment';

        return response($file['body'], 200, [
            'Content-Type' => $file['mime'],
            'Content-Disposition' => $disposition.'; filename="'.addcslashes($file['filename'], '"\\').'"',
            'Cache-Control' => $media->isPrivate() ? 'private, no-store, max-age=0' : 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function replace(Request $request, Media $media): JsonResponse
    {
        abort_unless($this->policy->modify($request->user(), $media), 403);
        $cfg = $this->cloudinary->collectionConfig($media->collection);
        $request->validate(['file' => ['required', 'file', 'mimes:'.implode(',', $cfg['mimes']), 'max:'.$cfg['max_kb']]]);

        $media = $this->cloudinary->replace($media, $request->file('file'), $request->user());
        $this->audit->log('media.replaced', $media);

        return response()->json(['data' => $media]);
    }

    public function destroy(Request $request, Media $media): JsonResponse
    {
        abort_unless($this->policy->modify($request->user(), $media), 403);
        $this->cloudinary->delete($media);
        $this->audit->log('media.deleted', $media);

        return response()->json(['message' => 'File deleted.']);
    }

    private function resolveOwner(?string $type, ?int $id, $user): ?Model
    {
        if (! $type) {
            return null;
        }
        $model = (self::OWNERS[$type])::findOrFail($id);
        if ($user->isCustomer() && $model->user_id !== $user->id) {
            abort(404);
        }
        if ($user->hasRole('insurance_partner') && ($model->insurance_partner_id ?? null) !== $user->insurance_partner_id) {
            abort(404);
        }

        return $model;
    }
}
