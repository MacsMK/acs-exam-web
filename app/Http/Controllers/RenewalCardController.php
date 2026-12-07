<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\UpdateRenewalCardRequest;
use App\Services\TeacherSubscriptionService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RenewalCardController extends Controller
{
    public function edit(Request $request): View|RedirectResponse
    {
        $teacher = $request->user();
        $subscription = $teacher->subscription;
        if (! $subscription?->canManageRenewalCard()) {
            return to_route('teacher.subscription.index')->withErrors(['subscription' => 'Se necesita una suscripción vigente o en reintento para autorizar una tarjeta']);
        }

        return view('teacher.subscription.renewal-card', compact('teacher', 'subscription'));
    }

    public function update(UpdateRenewalCardRequest $request, TeacherSubscriptionService $service): RedirectResponse
    {
        try {
            $service->updateRenewalCard($request->user(), $request->validated(), $request->ip(), $request->userAgent());
        } catch (DomainException $error) {
            return to_route('teacher.subscription.index')->withErrors(['subscription' => $error->getMessage()]);
        }

        return to_route('teacher.subscription.index')->with('status', 'Tarjeta de renovación autorizada');
    }
}
