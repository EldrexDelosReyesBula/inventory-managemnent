<?php

namespace App\Http\Controllers;

use App\Services\OnePassInboxService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * JSON endpoints backing the dedicated Notifications page's OnePass inbox tab.
 * The member's OnePass access token stays server-side in the session.
 */
class OnePassNotificationsController extends Controller
{
    public function index(Request $request, OnePassInboxService $inbox): JsonResponse
    {
        $token = $request->session()->get('onepass_access_token');

        return response()->json($inbox->list(
            is_string($token) ? $token : null,
            max(1, (int) $request->query('page', 1)),
            min(50, max(1, (int) $request->query('per_page', 20))),
            $request->boolean('unread')
        ));
    }

    public function markRead(Request $request, string $notification, OnePassInboxService $inbox): JsonResponse
    {
        $token = $request->session()->get('onepass_access_token');
        $result = $inbox->markRead(is_string($token) ? $token : null, $notification);

        return response()->json($result, $result['status'] === 'failed' ? 502 : 200);
    }
}
