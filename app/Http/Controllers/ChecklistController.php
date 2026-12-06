<?php

namespace App\Http\Controllers;

use App\Models\MoveInChecklist;
use App\Models\MoveInChecklistItem;
use App\Models\MoveInChecklistPhoto;
use App\Models\Tenancy;
use App\Models\User;
use App\Support\ChecklistPhotos;
use App\Support\TenantRooms;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Move-in checklist (Phase B, adviser item 5). Per area (room, bathroom, furniture, appliances, keys) every item gets a
 * condition (Good / Has damage / Missing), a note and up to 3 private photos.
 * - Only the contract's tenant and the room's landlord can open, fill or see it. Admins and everyone else: 403 (pages)
 *   or 404 (photos), like contracts and repair photos (need-to-know, Phase A).
 * - Both sides can fill it in while the contract is Active and it has not been sent.
 * - The tenant sends it (then it is locked for both); the landlord acknowledges it.
 */
class ChecklistController extends Controller
{
    private const PHOTO_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    public const PHOTO_KB = 5120;

    /** GET /contracts/{tenancy}/checklist */
    public function show(Request $request, Tenancy $tenancy): View
    {
        $party = $this->party($tenancy, $request->user());
        abort_unless($party !== null, 403);
        $tenancy->load('room.owner:user_id,name', 'user:user_id,name');

        // A contract that has ended shows what was saved; it never makes an empty list.
        $list = $tenancy->status === 'Active'
            ? MoveInChecklist::for($tenancy)
            : MoveInChecklist::where('tenancy_id', $tenancy->tenant_id)->first();
        $list?->load('items.photos');

        $msg = $request->session()->pull('msg');
        $isErr = $msg && str_starts_with($msg, 'err:');

        return view('checklists.show', [
            'contract' => $tenancy,
            'list' => $list,
            'party' => $party,
            'canEdit' => $list && ! $list->isLocked() && $tenancy->status === 'Active',
            'landlordFirst' => TenantRooms::landlordFirst($tenancy, 'the landlord'),
            'tenantFirst' => explode(' ', trim((string) $tenancy->user?->name))[0] ?: 'the tenant',
            'msg' => $isErr ? substr($msg, 4) : $msg,
            'isErr' => (bool) $isErr,
        ]);
    }

    /** POST /contracts/{tenancy}/checklist — save the conditions, notes and new photos (both sides, before it is sent). */
    public function save(Request $request, Tenancy $tenancy): RedirectResponse
    {
        $party = $this->party($tenancy, $request->user());
        abort_unless($party !== null, 403);
        $back = redirect()->route('checklists.show', $tenancy->tenant_id);
        if ($tenancy->status !== 'Active') {
            return $back->with('msg', 'err:This contract has ended. Its checklist can only be read.');
        }
        $list = MoveInChecklist::for($tenancy);
        if ($list->isLocked()) {
            return $back->with('msg', 'err:The checklist was already sent, so it cannot be changed.');
        }
        $items = $list->items()->withCount('photos')->get()->keyBy('item_key');
        $keys = $items->keys()->all();

        $v = Validator::make($request->all(), [
            'condition' => ['nullable', 'array'],
            'condition.*' => ['nullable', 'string', 'in:' . implode(',', array_keys(MoveInChecklist::CONDITIONS))],
            'note' => ['nullable', 'array'],
            'note.*' => ['nullable', 'string', 'max:500'],
            'photos' => ['nullable', 'array'],
            'photos.*' => ['nullable', 'array', 'max:' . MoveInChecklist::MAX_PHOTOS],
            'photos.*.*' => ['file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:' . self::PHOTO_KB],
        ], [
            'condition.*.in' => 'Please choose Good, Has damage or Missing.',
            'note.*.max' => 'Please keep each note to 500 characters or fewer.',
            'photos.*.max' => 'You can add up to ' . MoveInChecklist::MAX_PHOTOS . ' pictures for each item.',
            'photos.*.*.uploaded' => 'A picture could not be uploaded. Please try a smaller picture.',
            'photos.*.*.image' => 'Pictures must be JPG, PNG or WEBP photos.',
            'photos.*.*.mimes' => 'Pictures must be JPG, PNG or WEBP photos.',
            'photos.*.*.max' => 'Each picture must be 5 MB or smaller.',
        ]);
        if ($v->fails()) {
            return $back->with('msg', 'err:' . $v->errors()->first())->withInput();
        }
        // Only this list's own items; anything else in the form is ignored.
        foreach (array_keys((array) $request->file('photos', [])) as $key) {
            if (! in_array($key, $keys, true)) {
                return $back->with('msg', 'err:Please add pictures to the items on the list.');
            }
            $files = (array) $request->file('photos.' . $key, []);
            if ($items[$key]->photos_count + count($files) > MoveInChecklist::MAX_PHOTOS) {
                return $back->with('msg', 'err:"' . $items[$key]->label . '" can have up to ' . MoveInChecklist::MAX_PHOTOS . ' pictures. Remove one first.')->withInput();
            }
        }

        // Photos first: if one can't be stored, nothing is saved.
        $stored = [];
        try {
            foreach ((array) $request->file('photos', []) as $key => $files) {
                foreach ((array) $files as $file) {
                    $mime = (string) $file->getMimeType();   // from the content, not the name
                    if (! isset(self::PHOTO_TYPES[$mime])) {
                        throw new \InvalidArgumentException('Unexpected checklist photo type.');
                    }
                    $name = Str::uuid()->toString() . '.' . self::PHOTO_TYPES[$mime];
                    ChecklistPhotos::store($file, $name);   // JPEGs re-encoded: EXIF (place, phone) dropped
                    $stored[] = ['key' => $key, 'filename' => $name, 'mime_type' => $mime, 'file_size' => (int) $file->getSize()];
                }
            }
        } catch (\Throwable $e) {
            report($e);
            foreach ($stored as $s) {
                ChecklistPhotos::delete($s['filename']);
            }

            return $back->with('msg', "err:We couldn't save your pictures right now. Please try again.")->withInput();
        }

        $conditions = (array) $request->input('condition', []);
        $notes = (array) $request->input('note', []);
        DB::transaction(function () use ($items, $conditions, $notes, $stored, $party, $request) {
            foreach ($items as $key => $item) {
                $changes = [];
                if (array_key_exists($key, $conditions) && $conditions[$key] !== null && $conditions[$key] !== '') {
                    $changes['condition'] = (string) $conditions[$key];
                }
                if (array_key_exists($key, $notes)) {
                    $note = trim(preg_replace('/[^\P{C}\n\t]/u', '', str_replace("\r\n", "\n", (string) $notes[$key])) ?? '');
                    $changes['note'] = $note === '' ? null : $note;
                }
                if ($changes) {
                    $item->fill($changes);
                    if ($item->isDirty()) {
                        $item->updated_by = $party;
                        $item->save();
                    }
                }
            }
            foreach ($stored as $s) {
                MoveInChecklistPhoto::create([
                    'item_id' => $items[$s['key']]->id, 'filename' => $s['filename'], 'mime_type' => $s['mime_type'],
                    'file_size' => $s['file_size'], 'uploaded_by' => $request->user()->user_id, 'created_at' => now(),
                ]);
            }
        });

        $n = count($stored);

        return $back->with('msg', 'Checklist saved' . ($n ? ' with ' . $n . ' new ' . ($n === 1 ? 'picture' : 'pictures') : '') . '.');
    }

    /** POST /contracts/{tenancy}/checklist/submit — the tenant sends it; every item needs a condition. Locks it. */
    public function submit(Request $request, Tenancy $tenancy): RedirectResponse
    {
        abort_unless($this->party($tenancy, $request->user()) === 'tenant', 403);
        $back = redirect()->route('checklists.show', $tenancy->tenant_id);
        if ($tenancy->status !== 'Active') {
            return $back->with('msg', 'err:This contract has ended. Its checklist can only be read.');
        }
        $list = MoveInChecklist::for($tenancy);
        if ($list->isLocked()) {
            return $back->with('msg', 'You already sent this checklist.');
        }
        if (! $request->boolean('confirm')) {
            return $back->with('msg', 'err:Please tick the box to confirm the checklist is right.');
        }
        $open = $list->items()->whereNull('condition')->count();
        if ($open > 0) {
            return $back->with('msg', 'err:Please choose Good, Has damage or Missing for every item first (' . $open . ' left).');
        }
        $list->update(['submitted_at' => now()]);

        return $back->with('msg', 'Checklist sent. ' . ucfirst(TenantRooms::landlordFirst($tenancy)) . ' can now see it and acknowledge it.');
    }

    /** POST /contracts/{tenancy}/checklist/acknowledge — the landlord saw the sent checklist (optional note). */
    public function acknowledge(Request $request, Tenancy $tenancy): RedirectResponse
    {
        abort_unless($this->party($tenancy, $request->user()) === 'landlord', 403);
        $back = redirect()->route('checklists.show', $tenancy->tenant_id);
        $list = MoveInChecklist::where('tenancy_id', $tenancy->tenant_id)->first();
        if (! $list || ! $list->isLocked()) {
            return $back->with('msg', 'err:The tenant has not sent the checklist yet.');
        }
        if ($list->acknowledged_at) {
            return $back->with('msg', 'You already acknowledged this checklist.');
        }
        $data = $request->validate(['landlord_note' => ['nullable', 'string', 'max:1000']], ['landlord_note.max' => 'Please keep the note to 1000 characters or fewer.']);
        $note = trim((string) ($data['landlord_note'] ?? ''));
        $list->update(['acknowledged_at' => now(), 'landlord_note' => $note === '' ? null : $note]);

        return $back->with('msg', 'Acknowledged. The tenant can see it.');
    }

    /** POST /checklist-photos/{photo}/delete — remove a photo before the checklist is sent (either side). */
    public function deletePhoto(Request $request, int $photo): RedirectResponse
    {
        $p = MoveInChecklistPhoto::with('item.checklist.tenancy.room')->find($photo);
        $tenancy = $p?->item?->checklist?->tenancy;
        abort_unless($tenancy && $this->party($tenancy, $request->user()) !== null, 404);
        $back = redirect()->route('checklists.show', $tenancy->tenant_id);
        if ($p->item->checklist->isLocked() || $tenancy->status !== 'Active') {
            return $back->with('msg', 'err:The checklist was already sent, so pictures cannot be removed.');
        }
        $name = $p->filename;
        $p->delete();
        ChecklistPhotos::delete($name);

        return $back->with('msg', 'Picture removed.');
    }

    /** GET /checklist-photos/{photo} — only the contract's tenant and the room's landlord; everyone else 404. */
    public function photo(Request $request, int $photo): Response
    {
        $p = MoveInChecklistPhoto::with('item.checklist.tenancy.room:room_id,owner_id')->find($photo);
        $tenancy = $p?->item?->checklist?->tenancy;
        abort_unless($tenancy && $this->party($tenancy, $request->user()) !== null, 404);
        $file = ChecklistPhotos::get($p->filename);
        abort_unless($file, 404);

        return response($file['body'], 200, [
            'Content-Type' => isset(self::PHOTO_TYPES[$p->mime_type]) ? $p->mime_type : 'application/octet-stream',
            'Content-Disposition' => 'inline; filename="checklist-photo-' . $p->id . '"',
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }

    /** 'tenant' (the contract's tenant), 'landlord' (the room's owner) or null (anyone else, admins included). */
    private function party(Tenancy $tenancy, User $user): ?string
    {
        if ($user->role === 'tenant' && (int) $tenancy->user_id === (int) $user->user_id) {
            return 'tenant';
        }
        $ownerId = $tenancy->room?->owner_id ?? \App\Models\Room::whereKey($tenancy->room_id)->value('owner_id');
        if ($user->isOwner() && $ownerId !== null && (int) $ownerId === (int) $user->user_id) {
            return 'landlord';
        }

        return null;
    }
}
