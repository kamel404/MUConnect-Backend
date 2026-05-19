<?php

namespace App\Http\Controllers;

use App\Models\TutoringOffer;
use App\Models\TutoringRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class TutoringOfferController extends Controller
{
    public function index(Request $request)
    {
        $query = TutoringOffer::with(['tutor', 'course'])
            ->withCount('requests')
            ->where('is_active', true);

        if ($request->filled('q')) {
            $search = $request->input('q');
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        if ($request->filled('course_id')) {
            $query->where('course_id', $request->input('course_id'));
        }

        if ($request->filled('mode')) {
            $query->where('mode', $request->input('mode'));
        }

        $perPage = $request->input('per_page', 8);

        return response()->json($query->latest()->paginate($perPage));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'title'          => 'required|string|max:255',
            'course_id'      => 'required|exists:courses,id',
            'description'    => 'nullable|string',
            'grade_achieved' => 'nullable|string|max:10',
            'mode'           => 'required|in:online,in_person,both',
            'availability'   => 'nullable|string|max:500',
        ]);

        $validated['tutor_id']  = Auth::id();
        $validated['is_active'] = true;

        $offer = TutoringOffer::create($validated);

        return response()->json($offer->load('tutor', 'course'), 201);
    }

    public function show($id)
    {
        $offer = TutoringOffer::with(['tutor', 'course'])
            ->withCount('requests')
            ->findOrFail($id);

        $offer->already_requested = TutoringRequest::where('offer_id', $id)
            ->where('student_id', Auth::id())
            ->exists();

        return response()->json($offer);
    }

    public function update(Request $request, $id)
    {
        $offer = TutoringOffer::findOrFail($id);

        if ($offer->tutor_id !== Auth::id()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $validated = $request->validate([
            'title'          => 'sometimes|string|max:255',
            'description'    => 'nullable|string',
            'grade_achieved' => 'nullable|string|max:10',
            'mode'           => 'sometimes|in:online,in_person,both',
            'availability'   => 'nullable|string|max:500',
            'is_active'      => 'sometimes|boolean',
        ]);

        $offer->update($validated);

        return response()->json($offer->load('tutor', 'course'));
    }

    public function destroy($id)
    {
        $offer = TutoringOffer::findOrFail($id);

        if ($offer->tutor_id !== Auth::id()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $offer->delete();

        return response()->json(['message' => 'Offer deleted successfully']);
    }

    public function myOffers(Request $request)
    {
        $offers = TutoringOffer::with(['course'])
            ->withCount('requests')
            ->where('tutor_id', Auth::id())
            ->latest()
            ->paginate($request->input('per_page', 8));

        return response()->json($offers);
    }

    public function sendRequest(Request $request, $offerId)
    {
        $offer = TutoringOffer::findOrFail($offerId);

        if ($offer->tutor_id === Auth::id()) {
            return response()->json(['message' => 'You cannot request your own tutoring offer'], 422);
        }

        $existing = TutoringRequest::where('offer_id', $offerId)
            ->where('student_id', Auth::id())
            ->first();

        if ($existing) {
            return response()->json(['message' => 'You have already sent a request for this offer'], 422);
        }

        $validated = $request->validate([
            'message' => 'nullable|string|max:1000',
        ]);

        $tutoringRequest = TutoringRequest::create([
            'offer_id'   => $offerId,
            'student_id' => Auth::id(),
            'message'    => $validated['message'] ?? null,
            'status'     => 'pending',
        ]);

        return response()->json($tutoringRequest->load('student', 'offer.course'), 201);
    }

    public function incomingRequests(Request $request)
    {
        $requests = TutoringRequest::with(['student', 'offer.course'])
            ->whereHas('offer', fn($q) => $q->where('tutor_id', Auth::id()))
            ->latest()
            ->paginate($request->input('per_page', 10));

        return response()->json($requests);
    }

    public function outgoingRequests(Request $request)
    {
        $requests = TutoringRequest::with(['offer.tutor', 'offer.course'])
            ->where('student_id', Auth::id())
            ->latest()
            ->paginate($request->input('per_page', 10));

        return response()->json($requests);
    }

    public function updateRequest(Request $request, $requestId)
    {
        $tutoringRequest = TutoringRequest::with('offer')->findOrFail($requestId);

        if ($tutoringRequest->offer->tutor_id !== Auth::id()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $validated = $request->validate([
            'status' => 'required|in:accepted,rejected',
        ]);

        $tutoringRequest->update(['status' => $validated['status']]);

        return response()->json($tutoringRequest->load('student', 'offer.course'));
    }

    public function withdrawRequest($requestId)
    {
        $tutoringRequest = TutoringRequest::findOrFail($requestId);

        if ($tutoringRequest->student_id !== Auth::id()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        if ($tutoringRequest->status !== 'pending') {
            return response()->json(['message' => 'Cannot withdraw a non-pending request'], 422);
        }

        $tutoringRequest->delete();

        return response()->json(['message' => 'Request withdrawn successfully']);
    }
}
