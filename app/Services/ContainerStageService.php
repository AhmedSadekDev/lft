<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingContainer;
use App\Models\BookingContainerAgent;
use App\Models\BookingContainerStage;
use App\Models\DailyBookingContainer;
use Illuminate\Support\Facades\DB;

class ContainerStageService
{
    public const NAMES = [0 => 'specification', 1 => 'loading', 2 => 'unloading'];

    public function currentType(BookingContainer $container): int
    {
        return ! $container->superagent_specification_approved ? 0 : (! $container->superagent_loading_approved ? 1 : 2);
    }

    public function assignments(int $containerId, int $type)
    {
        return $this->forAssignmentStage(BookingContainerAgent::where('booking_container_id', $containerId), $type);
    }

    public function forAssignmentStage($query, int $type)
    {
        // Legacy rows use the assignment's own approval snapshot, just like the migration.
        return $query->where(function ($q) use ($type) {
            $q->where('booking_container_agents.stage_type', $type)
                ->orWhere(function ($legacy) use ($type) {
                    $legacy->whereNull('booking_container_agents.stage_type')->whereRaw(
                        'CASE WHEN COALESCE(booking_container_agents.superagent_specification_approved, 0) = 0 THEN 0 WHEN COALESCE(booking_container_agents.superagent_loading_approved, 0) = 0 THEN 1 ELSE 2 END = ?',
                        [$type]
                    );
                });
        });
    }

    public function assertAssigned(BookingContainer $container, int $type, int $agentId): void
    {
        abort_if($container->booking()->whereHas('invoice')->exists(), 409, 'تم إصدار فاتورة لهذا الطلب، ولم يعد متاحاً للمندوب.');
        abort_unless($this->assignments($container->id, $type)->where('agent_id', $agentId)->lockForUpdate()->first(), 403, 'المندوب غير مكلف بهذه المرحلة');
    }

    public function workflow(BookingContainer $container): int
    {
        return ShipmentWorkflow::of($container->booking);
    }

    public function assertInWorkflow(BookingContainer $container, int $type): void
    {
        abort_unless(isset(self::NAMES[$type]), 422, 'مرحلة غير صحيحة');
        abort_unless(ShipmentWorkflow::hasStage($this->workflow($container), $type), 422, 'هذه المرحلة غير موجودة في مسار هذا الطلب');
    }

    public function assertAvailable(BookingContainer $container, int $type): void
    {
        $this->assertInWorkflow($container, $type);
        if ($type === 1) {
            abort_unless($container->superagent_specification_approved && ($container->is_in_loading || $container->superagent_loading_approved), 409, 'التحميل لم يبدأ بعد');
        } elseif ($type === 2) {
            abort_unless($container->superagent_loading_approved, 409, 'يجب اعتماد التحميل أولاً');
        }
    }

    // Caller must hold the container lock for every stage mutation, including receipts.
    public function receipts(BookingContainer $container, int $type): BookingContainerStage
    {
        abort_unless(isset(self::NAMES[$type]), 422, 'مرحلة غير صحيحة');

        // A locking read is essential under MySQL REPEATABLE READ: an earlier expense
        // snapshot must not hide a closure committed while we waited for the container.
        return BookingContainerStage::lockForUpdate()->firstOrCreate(['booking_container_id' => $container->id, 'type_id' => $type]);
    }

    public function assertReceiptsOpen(BookingContainer $container, int $type, int $agentId): BookingContainerStage
    {
        $this->assertAssigned($container, $type, $agentId);
        $this->assertAvailable($container, $type);
        $stage = $this->receipts($container, $type);
        abort_if($stage->receipts_closed_at, 409, 'تم إقفال إيصالات المرحلة');

        return $stage;
    }

    /**
     * Expense receipts are open to the logged-in agent on any booking that has no invoice.
     * Stage assignment and the current operational stage stay required for completing work.
     */
    public function assertExpenseReceiptsOpen(BookingContainer $container, int $type, bool $allowClosed = false): BookingContainerStage
    {
        abort_unless(isset(self::NAMES[$type]), 422, 'مرحلة غير صحيحة');
        abort_if($container->booking()->whereHas('invoice')->exists(), 409, 'تم إصدار فاتورة لهذا الطلب، ولم يعد متاحاً للمندوب.');
        $stage = $this->receipts($container, $type);
        abort_if($stage->receipts_closed_at && ! $allowClosed, 409, 'تم إقفال إيصالات المرحلة');

        return $stage;
    }

    public function assign(int $containerId, array $agentIds, ?int $type = null): int
    {
        return DB::transaction(function () use ($containerId, $agentIds, $type) {
            $container = BookingContainer::lockForUpdate()->findOrFail($containerId);
            $type = $type ?? $this->currentType($container);
            $this->assertInWorkflow($container, $type);
            abort_unless(\App\Models\Agent::whereIn('id', $agentIds)->count() === count(array_unique($agentIds)), 422, 'مندوب غير موجود');
            abort_if($container->booking()->whereHas('invoice')->exists(), 409, 'تم إصدار فاتورة لهذا الطلب، ولم يعد متاحاً للإسناد.');
            abort_if($container->{'superagent_'.self::NAMES[$type].'_approved'}, 409, 'المرحلة معتمدة بالفعل؛ اختر المرحلة الحالية للإسناد أو أرسل الطلب بدون type_id.');
            abort_if($container->stages()->where('type_id', $type)->whereNotNull('receipts_closed_at')->exists(), 409, 'إيصالات المرحلة مقفولة؛ لا يمكن إسنادها مجدداً.');
            if ($type === 1) {
                abort_unless($container->superagent_specification_approved, 409, 'يجب اعتماد التخصيص أولاً');
            }
            if ($type === 2) {
                $this->assertAvailable($container, $type);
            }
            // Replace only this phase's assignees; other phases retain their access.
            $this->assignments($containerId, $type)->whereNotIn('agent_id', $agentIds)->delete();
            foreach (array_unique($agentIds) as $agentId) {
                $row = [
                    'booking_container_id' => $containerId,
                    'agent_id' => $agentId,
                    'stage_type' => $type,
                    'booking_container_status' => $type,
                    'superagent_specification_approved' => (int) $container->superagent_specification_approved,
                    'superagent_loading_approved' => (int) $container->superagent_loading_approved,
                    'superagent_unloading_approved' => (int) $container->superagent_unloading_approved,
                    'is_in_loading' => (int) $container->is_in_loading,
                ];
                $assignment = $this->assignments($containerId, $type)->where('agent_id', $agentId)->first()
                    ?? new BookingContainerAgent;
                $assignment->fill($row)->save();
            }

            return $type;
        });
    }

    public function complete(int $containerId, int $type, ?int $agentId = null): bool
    {
        return DB::transaction(function () use ($containerId, $type, $agentId) {
            $container = BookingContainer::lockForUpdate()->findOrFail($containerId);
            $this->assertAvailable($container, $type);
            if ($agentId !== null) {
                $this->assertAssigned($container, $type, $agentId);
            }
            $field = self::NAMES[$type].'_completed_at';
            if ($container->$field || $container->{'superagent_'.self::NAMES[$type].'_approved'} || (int) $container->status >= $type + 1) {
                return false;
            }
            $now = now();
            $newStatus = max((int) $container->status, $type + 1);
            $container->update(['status' => $newStatus, $field => $now]);
            // Keep pivot status aligned so superagent lists still resolve the responsible agent.
            $this->assignments($containerId, $type)->update([
                $field => $now,
                'booking_container_status' => $newStatus,
            ]);
            DailyBookingContainer::where('booking_container_id', $containerId)->update(['booking_container_status' => $newStatus]);

            return true;
        });
    }

    /**
     * Inbound "صرف وارد" often finishes operationally (number + photo + delivery policy)
     * without a separate loading-letter upload. Mark the loading slot complete so the
     * superagent list flips is_loading_done and can approve into التعتيق.
     */
    public function isInboundReleaseReady(BookingContainer $container): bool
    {
        if (ShipmentWorkflow::of($container->booking) !== ShipmentWorkflow::INBOUND) {
            return false;
        }
        if ($container->isStageCompleted(1) || (int) $container->superagent_loading_approved === 1) {
            return false;
        }
        if (! $container->superagent_specification_approved || ! $container->is_in_loading) {
            return false;
        }
        if (! filled($container->container_no)) {
            return false;
        }
        // Type 1 = صورة الحاوية (paper row is created when the agent uploads).
        if (! $container->bookingPapers()->where('type', 1)->exists()) {
            return false;
        }

        return $container->delivery_policies()->exists();
    }

    /**
     * @return bool true when this call newly completed the loading stage
     */
    public function completeInboundReleaseIfReady(int $containerId, ?int $agentId = null): bool
    {
        return DB::transaction(function () use ($containerId, $agentId) {
            $container = BookingContainer::with('booking')->lockForUpdate()->findOrFail($containerId);
            if (! $this->isInboundReleaseReady($container)) {
                return false;
            }
            // If this agent is not on the loading assignment, still mark complete for the superagent sync.
            if ($agentId !== null && ! $this->assignments($container->id, 1)->where('agent_id', $agentId)->exists()) {
                $agentId = null;
            }

            return $this->complete($container->id, 1, $agentId);
        });
    }

    /**
     * Agent completes one stage for every unfinished container on the booking.
     * Used for specification so a multi-container booking moves together.
     * Agent must already be assigned to at least one container on that stage;
     * missing per-container assignments are attached (without removing other agents).
     *
     * @return int[] completed container ids
     */
    public function completeBooking(int $bookingId, int $type, int $agentId): array
    {
        return DB::transaction(function () use ($bookingId, $type, $agentId) {
            abort_unless(isset(self::NAMES[$type]), 422, 'مرحلة غير صحيحة');
            $booking = Booking::query()->lockForUpdate()->findOrFail($bookingId);
            abort_if($booking->invoice()->exists(), 409, 'تم إصدار فاتورة لهذا الطلب، ولم يعد متاحاً للمندوب.');

            $containers = BookingContainer::where('booking_id', $bookingId)->orderBy('id')->lockForUpdate()->get();
            abort_if($containers->isEmpty(), 404, 'لا توجد حاويات لهذا الحجز');

            $assignedAny = $containers->contains(
                fn (BookingContainer $c) => (bool) $this->assignments($c->id, $type)->where('agent_id', $agentId)->first()
            );
            abort_unless($assignedAny, 403, 'المندوب غير مكلف بهذه المرحلة');

            $completed = [];
            foreach ($containers as $container) {
                $this->assertInWorkflow($container, $type);
                if (! $this->assignments($container->id, $type)->where('agent_id', $agentId)->first()) {
                    $this->ensureAgentAssignment($container, $type, $agentId);
                }
                if ($this->complete($container->id, $type, $agentId)) {
                    $completed[] = (int) $container->id;
                }
            }

            return $completed;
        });
    }

    /**
     * Attach agent to a stage without replacing existing assignees.
     */
    private function ensureAgentAssignment(BookingContainer $container, int $type, int $agentId): void
    {
        $existing = $this->assignments($container->id, $type)->where('agent_id', $agentId)->first();
        if ($existing) {
            return;
        }

        BookingContainerAgent::create([
            'booking_container_id' => $container->id,
            'agent_id' => $agentId,
            'stage_type' => $type,
            'booking_container_status' => $type,
            'superagent_specification_approved' => (int) $container->superagent_specification_approved,
            'superagent_loading_approved' => (int) $container->superagent_loading_approved,
            'superagent_unloading_approved' => (int) $container->superagent_unloading_approved,
            'is_in_loading' => (int) $container->is_in_loading,
        ]);
    }

    /**
     * @param  bool  $fromDashboard  dashboard admins may still close stages of an invoiced booking
     */
    public function approve(int $containerId, int $type, ?int $superagentId = null, bool $fromDashboard = false): bool
    {
        return DB::transaction(function () use ($containerId, $type, $superagentId, $fromDashboard) {
            $container = BookingContainer::lockForUpdate()->findOrFail($containerId);
            abort_if(! $fromDashboard && $container->booking()->whereHas('invoice')->exists(), 409, 'تم إصدار فاتورة لهذا الطلب، ولم يعد متاحاً.');
            $this->assertAvailable($container, $type);
            $name = self::NAMES[$type];
            $flag = 'superagent_'.$name.'_approved';
            if ($container->$flag) {
                return false;
            }
            $now = now();
            $workflow = $this->workflow($container);
            $values = [$flag => 1, $name.'_approved_at' => $now, $name.'_completed_at' => $container->{$name.'_completed_at'} ?: $now];
            $status = max((int) $container->status, $type + 1);
            // Specification approval puts the container in waiting; paths without waiting go straight to their next stage.
            if ($type === 0) {
                $direct = ! ShipmentWorkflow::hasWaiting($workflow);
                $values['is_in_loading'] = (int) $direct;
                $values['moved_to_loading_at'] = $direct ? ($container->moved_to_loading_at ?: $now) : null;
            }
            // The last stage of a short path closes the unused slots, so it is finished everywhere.
            if ($type > 0 && $type === ShipmentWorkflow::lastStage($workflow)) {
                foreach (self::NAMES as $later => $laterName) {
                    if ($later > $type) {
                        $values += ['superagent_'.$laterName.'_approved' => 1, $laterName.'_approved_at' => $now, $laterName.'_completed_at' => $container->{$laterName.'_completed_at'} ?: $now];
                    }
                }
                $status = count(self::NAMES);
            }
            $container->update($values + ['status' => $status]);
            $this->assignments($containerId, $type)->update($values + ['stage_type' => $type]);
            $dailyUpdate = ['booking_container_status' => $container->status];
            foreach ($values as $column => $value) {
                if (str_starts_with($column, 'superagent_') || in_array($column, ['is_in_loading', 'moved_to_loading_at'], true)) {
                    $dailyUpdate[$column] = $value;
                }
            }
            DailyBookingContainer::where('booking_container_id', $containerId)->update($dailyUpdate);

            return true;
        });
    }

    /**
     * Containers of the booking that are ready for the stage approval and not yet approved.
     * Loading only covers containers already moved to loading; unloading needs approved loading.
     *
     * @return int[]
     */
    public function bookingContainersAwaitingApproval(int $bookingId, int $type): array
    {
        abort_unless(isset(self::NAMES[$type]), 422, 'مرحلة غير صحيحة');
        abort_unless(ShipmentWorkflow::hasStage(ShipmentWorkflow::of(\App\Models\Booking::find($bookingId)), $type), 422, 'هذه المرحلة غير موجودة في مسار هذا الطلب');
        $flag = 'superagent_'.self::NAMES[$type].'_approved';
        $query = BookingContainer::where('booking_id', $bookingId)
            ->where(fn ($q) => $q->where($flag, 0)->orWhereNull($flag));
        if ($type === 1) {
            $query->where('superagent_specification_approved', 1)->where('is_in_loading', 1);
        } elseif ($type === 2) {
            $query->where('superagent_loading_approved', 1);
        }
        $ids = $query->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();

        // A repeated booking approval is a no-op; a booking with nothing ready is a conflict.
        abort_if(! $ids && ! BookingContainer::where('booking_id', $bookingId)->where($flag, 1)->exists(), 409, 'لا توجد حاويات جاهزة لهذه المرحلة في البوكينج');

        return $ids;
    }

    /**
     * Approve one stage for every ready container of the booking in a single transaction.
     *
     * @return int[] ids of the containers this call approved
     */
    public function approveBooking(int $bookingId, int $type, ?int $superagentId = null): array
    {
        return DB::transaction(function () use ($bookingId, $type, $superagentId) {
            $approved = [];
            foreach ($this->bookingContainersAwaitingApproval($bookingId, $type) as $id) {
                if ($this->approve($id, $type, $superagentId)) {
                    $approved[] = $id;
                }
            }

            return $approved;
        });
    }

    /**
     * Close the reviewed receipts independently of operational stage approval.
     */
    public function closeReceipts(int $containerId, int $type, int $superagentId, int $version): BookingContainerStage
    {
        return DB::transaction(function () use ($containerId, $type, $superagentId, $version) {
            $container = BookingContainer::lockForUpdate()->findOrFail($containerId);
            $stage = $this->receipts($container, $type);
            if ($stage->receipts_closed_at) {
                return $stage; // already closed — idempotent
            }
            $this->assertAvailable($container, $type);
            abort_unless($stage->version === $version, 409, 'تغيرت إيصالات المرحلة؛ راجعها مجدداً قبل الإقفال');
            $stage->update(['receipts_closed_at' => now(), 'receipts_closed_by' => $superagentId, 'version' => $stage->version + 1]);

            return $stage;
        });
    }

    public function moveToLoading(array $containerIds, bool $toLoading): void
    {
        DB::transaction(function () use ($containerIds, $toLoading) {
            $containers = BookingContainer::whereIn('id', $containerIds)->orderBy('id')->lockForUpdate()->get();
            foreach ($containers as $container) {
                abort_unless(ShipmentWorkflow::hasWaiting($this->workflow($container)), 409, 'لا توجد مرحلة انتظار في مسار هذا الطلب');
                abort_unless($container->superagent_specification_approved, 409, 'يجب اعتماد التخصيص أولاً');
                abort_if($container->status >= 2 || $container->superagent_loading_approved, 409, 'لا يمكن تغيير قائمة الانتظار بعد انتهاء التحميل');
                $values = ['is_in_loading' => (int) $toLoading, 'moved_to_loading_at' => $toLoading ? ($container->moved_to_loading_at ?: now()) : null];
                $container->update($values);
                $this->assignments($container->id, 1)->update($values);
                DailyBookingContainer::where('booking_container_id', $container->id)->update($values);
            }
        });
    }

    public function returnToPreviousStage(int $containerId, int $expectedStatus): void
    {
        DB::transaction(function () use ($containerId, $expectedStatus) {
            $container = BookingContainer::lockForUpdate()->findOrFail($containerId);
            abort_unless((int) $container->status === $expectedStatus, 409, __('container_stages.status_changed'));
            abort_unless($expectedStatus >= 1 && $expectedStatus <= 3, 422, __('container_stages.already_specification'));
            abort_if($container->booking()->whereHas('invoice')->exists(), 409, __('container_stages.invoiced'));

            // A finished short path returns to its own last stage, not to the unused slot.
            $target = min($expectedStatus - 1, ShipmentWorkflow::lastStage($this->workflow($container)));
            // Dashboard rollback cancels later assignments, including automatic ones.
            // Later assignments are deleted; expenses are retained and closed receipts are reopened.
            foreach (array_keys(self::NAMES) as $type) {
                if ($type > $target) {
                    $this->assignments($containerId, $type)->delete();
                }
            }
            $this->rewind($containerId, $target);
        });
    }

    public function rewind(int $containerId, int $target): void
    {
        DB::transaction(function () use ($containerId, $target) {
            $container = BookingContainer::lockForUpdate()->findOrFail($containerId);
            abort_if($container->booking()->whereHas('invoice')->exists(), 409, __('container_stages.invoiced'));
            $lastStage = ShipmentWorkflow::lastStage($this->workflow($container));
            $status = min((int) $container->status, $lastStage + 1);
            abort_unless(in_array($target, [0, 1, 2], true) && $target <= $lastStage && $target < $status, 422, __('container_stages.invalid_return'));
            abort_if($status > $target + 1, 409, __('container_stages.cannot_skip'));
            foreach (array_keys(self::NAMES) as $type) {
                abort_if($type > $target && $this->assignments($containerId, $type)->exists(), 409, __('container_stages.next_assigned'));
            }

            $container->stages()->where('type_id', '>=', $target)->whereNotNull('receipts_closed_at')->update([
                'receipts_closed_at' => null,
                'receipts_closed_by' => null,
                'version' => DB::raw('version + 1'),
            ]);
            $values = ['status' => $target];
            if ($target === 0) {
                $values['is_in_loading'] = 0;
                $values['moved_to_loading_at'] = null;
            }
            if ($target === 1) {
                $values['is_in_loading'] = 1;
                $values['moved_to_loading_at'] = $container->moved_to_loading_at ?: now();
            }
            foreach (self::NAMES as $type => $name) {
                if ($type >= $target) {
                    $values['superagent_'.$name.'_approved'] = 0;
                    $values[$name.'_completed_at'] = null;
                    $values[$name.'_approved_at'] = null;
                }
            }
            $container->update($values);
            unset($values['status']);
            $this->assignments($containerId, $target)->update($values + ['booking_container_status' => $target, 'stage_type' => $target]);
            $dailyValues = ['booking_container_status' => $target];
            foreach (self::NAMES as $type => $name) {
                if ($type >= $target) {
                    $dailyValues['superagent_'.$name.'_approved'] = 0;
                }
            }
            if ($target <= 1) {
                $dailyValues += ['is_in_loading' => $target, 'moved_to_loading_at' => $container->moved_to_loading_at];
            }
            DailyBookingContainer::where('booking_container_id', $containerId)->update($dailyValues);
        });
    }

    /**
     * @param  int[]|null  $workflows  null = every path (specification is shared by all of them)
     */
    public function visibleContainers(int $agentId, int $type, ?array $workflows = null)
    {
        abort_unless(isset(self::NAMES[$type]), 422, 'مرحلة غير صحيحة');
        $flag = 'superagent_'.self::NAMES[$type].'_approved';
        // بعد اعتماد التشغيل تختفي الحاوية فورًا من قائمة المندوب للمرحلة الحالية.
        $query = BookingContainer::whereDoesntHave('booking.invoice')->whereHas('agents', function ($q) use ($agentId, $type) {
            $this->forAssignmentStage($q->where('agents.id', $agentId), $type);
        })->where(fn ($q) => $q->where($flag, 0)->orWhereNull($flag))->whereDoesntHave('stages', function ($q) use ($type) {
            $q->where('type_id', $type)->whereNotNull('receipts_closed_at');
        });
        // Clearance (and other dashboard-only paths) never appear in the agent app.
        $query->whereHas('booking', fn ($booking) => ShipmentWorkflow::constrainMobileBookings($booking));
        if ($type === 1) {
            $query->where('superagent_specification_approved', 1)->where('is_in_loading', 1);
        } elseif ($type === 2) {
            $query->where('superagent_loading_approved', 1);
        }
        if ($workflows !== null) {
            $query->whereHas('booking', fn ($booking) => ShipmentWorkflow::constrainBookings($booking, $workflows));
        }

        return $query;
    }
}
