<?php

namespace App\Http\Controllers;

use App\Models\ServiceRequest;
use App\Services\Activity;
use App\Services\Notifier;
use Illuminate\Http\Request;

class RequestController extends Controller
{
    public function index(Request $r)
    {
        $q = ServiceRequest::with(['customer', 'user', 'subscription', 'handler']);
        $r->filled('status') ? $q->where('status', $r->status) : $q->whereIn('status', ['open', 'in_progress']);
        return view('requests.index', ['requests' => $q->latest()->paginate(per_page())->withQueryString()]);
    }

    public function update(Request $r, ServiceRequest $serviceRequest)
    {
        $d = $r->validate(['status' => 'required|in:' . implode(',', array_keys(ServiceRequest::STATUSES)), 'staff_note' => 'nullable|string|max:5000']);
        $was = $serviceRequest->status;
        $serviceRequest->update($d + ['handled_by' => $r->user()->id, 'closed_at' => in_array($d['status'], ['done', 'declined']) ? now() : null]);
        Activity::log('request ' . $serviceRequest->id . ' ' . $was . ' → ' . $d['status'], $serviceRequest->customer);
        if ($was !== $d['status'] && $serviceRequest->user?->email) {
            Notifier::send($serviceRequest->user->email, 'Your Request: ' . ServiceRequest::TYPES[$serviceRequest->type] . ' — ' . ServiceRequest::STATUSES[$d['status']], array_filter([
                'Your request "' . \Illuminate\Support\Str::limit($serviceRequest->details, 120) . '" is now ' . strtolower(ServiceRequest::STATUSES[$d['status']]) . '.',
                $d['staff_note'] ? 'Note from Vcloud-Kitbox: ' . $d['staff_note'] : null,
            ]), route('customer.requests'), 'View Requests');
        }
        return back()->with('ok', 'Request updated' . ($was !== $d['status'] ? ' and the customer told.' : '.'));
    }
}
