<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Complaint;
use App\Models\ComplaintNote;
use Illuminate\Http\Request;

/**
 * Dahili notlar: yalnızca belediye personeli (EnsureAdmin) okuyabilir ve yazabilir.
 * Şikayet edene, misafire ve herkese açık uçlara hiçbir zaman gösterilmez.
 */
class NoteController extends Controller
{
    private function format(ComplaintNote $note, int $viewerId): array
    {
        return [
            'id' => $note->id,
            'complaint_id' => $note->complaint_id,
            'body' => $note->body,
            'author_name' => $note->author?->name ?? 'Silinmiş personel',
            'is_mine' => (int) $note->author_id === $viewerId,
            'created_at' => $note->created_at,
        ];
    }

    public function index(Request $request, Complaint $complaint)
    {
        $viewerId = (int) $request->user()->id;

        $notes = ComplaintNote::with('author:id,name')
            ->where('complaint_id', $complaint->id)
            ->orderBy('id')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $notes->map(fn ($n) => $this->format($n, $viewerId))->values(),
        ]);
    }

    public function store(Request $request, Complaint $complaint)
    {
        $validated = $request->validate([
            'body' => 'required|string|min:1|max:1000',
        ]);

        $note = ComplaintNote::create([
            'complaint_id' => $complaint->id,
            'author_id' => $request->user()->id,
            'body' => trim($validated['body']),
        ]);
        $note->load('author:id,name');

        return response()->json([
            'success' => true,
            'data' => $this->format($note, (int) $request->user()->id),
        ], 201);
    }

    // Kendi notunu herkes silebilir; Yönetici (super_admin) her notu silebilir.
    public function destroy(Request $request, ComplaintNote $note)
    {
        $user = $request->user();

        if ((int) $note->author_id !== (int) $user->id && $user->role !== 'super_admin') {
            return response()->json([
                'success' => false,
                'message' => 'Bu notu silme yetkiniz yok.',
            ], 403);
        }

        $note->delete();

        return response()->json(['success' => true]);
    }
}
