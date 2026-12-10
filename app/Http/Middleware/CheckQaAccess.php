<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Strict ALLOWLIST for the QA / Sales Agent (qa) role.
 *
 * Only routes in the allowed list are accessible; EVERYTHING else returns 403 —
 * even if the URL is known. This mirrors Andrew's spec: "pag wala sa list ng
 * nav bar, hindi nila ma-access".
 *
 * QA is configured like the Class Production Manager (prod_manager) but with
 * these features REMOVED:
 *   ❌ Delay List
 *   ❌ Production Feedback list page (can still store feedback per sale)
 *   ❌ Bell/notify buttons on Manager Order List
 *   ❌ Approve reprocess / additional (add-on) approval
 *   ❌ Request refund
 *   ❌ Dashboard access
 *   ❌ Calendar drag & drop (view only)
 *
 * ADDED (sales agent side):
 *   ✅ Customers
 *   ✅ Add New Sale
 *   ✅ My Sales Dashboard
 *
 * All sales access is scoped to the Class department (department_id = 4)
 * inside the controllers.
 */
class CheckQaAccess
{
    /**
     * Route names a QA / Sales Agent MAY access (allowlist).
     */
    /**
     * (2026-12-02, Andrew) Ang BUONG mundo ng Warehouse TV account.
     * Wala itong ibang page — slideshow lang.
     */
    protected array $slideshowOnlyRoutes = [
        'production.queue-slideshow',
        'production.queue-slideshow.data',
        // (2026-12-03, Andrew) Warehouse TV — read-only Queue List page din.
        // Walang download/video dito; sariling controller gate pa rin ang final.
        'production.queue-list',
        'dashboard',
        'logout',
        'profile.avatar.update',
    ];

    protected array $allowedRoutes = [
        // Nav: Production → Kanban Board (Class only, scoped in controller)
        'sales.prototype.kanban',
        'sales.prototype.update-status',
        'sales.prototype.priority',
        'sales.prototype.details',
        'sales.prototype.show',

        // Production slip (print & PDF) — Class only, scoped in controller
        'sales.prototype.print-slip',
        'sales.prototype.print-slip.pdf',

        // Audit history (read-only logs, used by show page comments/audit section)
        'sales.prototype.audit-history',
        // Payment audit logs endpoint (kanban audit fetch) — read-only
        'sales.audit-logs',
        // Comments endpoint (AJAX-loaded comments on the show page)
        'sales.prototype.comments',

        // Uploads on the Sale Show page (File Screenshot / Approved Sample Color /
        // Mockups) — QA/Sales Agent can only manage their OWN sales
        // (ownership is enforced in the controller)
        'sales.prototype.upload-design-image',
        'sales.prototype.delete-design-image',

        // Tag buttons sa Show page (Andrew 2026-10-25) — QA/Sales Agent, own sale only:
        // File Screenshot → FOR SAMPLE, Approved Sample Color → FOR FORMAT.
        // Server-side ang lahat ng locks (stage, pending approvals, may check sa slip).
        'sales.prototype.tag-for-sample',
        'sales.prototype.tag-for-format',
        'sales.prototype.upload-mockup',
        'sales.prototype.delete-mockup',
        'sales.prototype.set-main-mockup',

        // Add Product (Sale Show page / sublimation modal) — QA/Sales Agent can submit
        // an ADDITION for their OWN sale (ownership enforced in the controller).
        // Added 2026-10-21 (Andrew): QA got "Network error: Unexpected token '<'" on
        // add-product — route was missing here, so the middleware returned a 403 HTML
        // page and the modal's r.json() choked on the DOCTYPE.
        'sales.prototype.add-product',

        // Reprocess Order (Sale Show page) — QA/Sales Agent can SUBMIT a reprocess for
        // their own sale; the request still goes to Manager approval (nothing auto-applies).
        // Added 2026-10-16 (Andrew): QA got 403 "Unauthorized access." on submit — the
        // route was missing here kahit visible ang "Reprocess Order" button sa show page.
        'sales.prototype.reprocess-order',

        // Pending add-on count badge (kanban/card headers)
        'sales.prototype.addon.pending-count',

        // Production checklist & additional production slip (used inside calendar/kanban modals)
        'api.production.checklist.get',
        'api.production.checklist.save',
        'api.production.additional.get',

        // Nav: Production → Manager List (Class only, scoped in controller)
        'sales.prototype.list',

        // Nav: Production → Priority Mockup Slideshow (read-only; Class only, scoped in controller)
        // Added 2026-10-25 (Andrew): QA (Arsen) got 403 kahit nasa nav bar ang
        // "Priority Slideshow" — route family was missing from this allowlist.
        'sales.prototype.priority-slideshow',
        'sales.prototype.priority-slideshow.data',
        'sales.prototype.priority-slideshow.video',
        'sales.prototype.priority-slideshow.video.status',
        'sales.prototype.priority-slideshow.video.file',

        // Nav: Production → Backjob List (Class only, scoped in controller)
        'sales.prototype.backjobs',

        // Nav: Production → Calendar (VIEW ONLY — NO reschedule/drag)
        'sales.prototype.calendar',
        'sales.prototype.calendar-data',

        // Nav: Production → GA Job List (view; assign/complete gated in controller)
        'sales.prototype.ga-order-list',
        'sales.prototype.ga-assign',
        'sales.prototype.ga-unassign',
        'sales.prototype.ga-complete',

        // Feedback per sale (store allowed — list page & status changes NOT allowed)
        'sales.prototype.production-feedback.store',

        // Comments & notifications
        'sales.prototype.add-comment',
        'sales.prototype.notification-read',
        'sales.prototype.notifications-read-all',

        // Urgent notification response (modal reason → posted to sale comments)
        'sales.prototype.respond-urgent',

        // Freebie Slips — QA/Sales Agent can view + add freebie requests & mark slips done
        // (Class-scoped; request gating also in FreebieSlipController)
        'sales.prototype.freebie.pending',
        'sales.prototype.freebie.request',
        'sales.prototype.freebie.done',
        'sales.prototype.freebie.check',

        // Replacement — QA (Mary Ann #31) got "Unauthorized access" sa sale page
        // kapag ginagamit ang replacement. Nasa `allowedRoutes` lang dapat ang
        // route names; ang `sales.prototype.show` ay kasama na pero ang POST
        // routes ay hiwalay na entries. (2026-12-10, Andrew)
        'sales.prototype.replacement.lookup',
        'sales.prototype.replacement.request',

        // Damage Reports — QA/Sales Agent can FILE + manage their own/reported damage reports
        // (same self-service set as the Prod Manager fix). Reviewer-only routes
        // (damage.review / damage.resolve / damage.dismiss) are EXCLUDED — the
        // controller's isReviewer() still guards them.
        'damage.index',
        'damage.create',
        'damage.store',
        'damage.show',
        'damage.update',
        'damage.comment',
        'damage.acknowledge',
        'damage.contest',

        // Layout Jobs — QA/Sales Agent: view list + create (tag GA) + link sa sale
        'sales.layout-jobs',
        'sales.layout-jobs.create',
        'sales.layout-jobs.store',
        'sales.layout-jobs.link-sale',
        'sales.layout-jobs.cancel',

        // Profile picture upload (avatar boxes on sidebar & top-right)
        'profile.avatar.update',

        // Nav: Business → Customers (own-created only, scoped in controller)
        'customers.index',
        'customers.show',

        // Nav: My Sales → My Sales Dashboard, Add New Sale
        'sales.team.dashboard',
        'sales.prototype.dashboard',

        // Nav: Team Board (read-only) — lahat ng nagbebenta dapat makakita.
        // Added 2026-10-22 (Andrew): hindi lumalabas/nag-403 para kina Emy at Mary Ann
        // dahil role nila ay `qa` (position: QA/Sales Agent) at wala ang routes sa allowlist.
        'sales.team.board',
        'sales.team.board.data',
        // Top 1 privilege: champion message (controller ang nagche-check kung #1).
        'sales.team.board.champion.message',

        // My Sales → My Delays (own delays only, scoped in controller)
        'sales.team.delays',

        // My Sales → Action Required gate, My Archived, Set Needed Time (time-request reply),
        // Mark Delayed — lahat para sa SARILING sales lang (ownership nasa controllers).
        // Idinagdag 2026-10-06 (Andrew): kung wala ito sa allowlist, 403 ang QA/Sales Agent
        // sa middleware kahit tama na ang controller — kaya hindi makapag-set ng time si Mary Ann.
        'sales.team.action-required',
        'sales.team.archived',
        'sales.team.submit-time',
        'sales.team.delay',

        // "Dumating na Backjob" ack sa Manager Order List Progress column.
        'sales.prototype.backjob-ack',

        // WH → CLASS delivery schedule (single global set, header ng Manager Order List).
        // Added 2026-10-22 (Andrew): QA can view + set.
        'sales.prototype.wh-class-schedule.save',

        // My Sales → Progress panel (JSON, "What's happening in production" button).
        // Added 2026-10-22 (Andrew): QA got 403 "Unauthorized access." on clicking
        // Progress sa My Sales — route name was missing sa allowlist.
        'sales.prototype.progress',

        // My Sales → Production Feedback list (own/Class feedback, scoped in controller)
        'sales.prototype.production-feedback.list',
        'sales.prototype.create',
        'api.sublimation-prices',
        'product-pricing.api.products-for-box',
        'product-pricing.api.filter-options',
        'api.printing.options',
        'sales.prototype.day-load',
        'sales.prototype.blocked-dates',
        'api.customers.check',
        'api.customers.search',
        'api.customers.show',
        'api.customers.save',
        'sales.prototype.store',
        'sales.prototype.agent.payment',
        'sales.prototype.agent.payment.store',

        // (2026-11-27, Andrew) Self-service pages na button sa "My Sales Dashboard":
        // My Pending Payment (sariling account lang, read-only). QA got 403 dito kasi
        // wala sa allowlist — nakikita ang button pero hindi mabuksan.
        'sales.team.pending-payment',
        'sales.team.active-jobs',
        'sales.prototype.pending-payment',

        // (2026-11-30, Andrew) Production Queue — TV slideshow + MP4 download.
        // Middleware allowlist lang ito; ANG CONTROLLER pa rin ang final gate
        // (admin + Mark Lorenz + Mary Ann lang). Read-only.
        'production.queue-list',
        'production.queue-slideshow',
        'production.queue-slideshow.download',
        'production.queue-slideshow.video',
        'production.queue-slideshow.data',
        // (2026-12-03, Andrew) Admin note sa TV slideshow (admin-only sa controller).
        'production.queue-slideshow.note',
        // (2026-12-02, Andrew) Warehouse TV account nav destinations.
        'dashboard',
    ];

    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        // (2026-12-02, Andrew) Warehouse TV account = slideshow lang talaga.
        // Sariling allowlist: kung gagamitin ang QA list, makakapasok siya sa
        // kanban/manager list.
        if ($user && method_exists($user, 'isQueueSlideshowOnly') && $user->isQueueSlideshowOnly()) {
            $route = $request->route();
            $name = $route ? $route->getName() : '';
            if ($name !== null && in_array($name, $this->slideshowOnlyRoutes, true)) {
                return $next($request);
            }
            abort(403, 'Unauthorized access.');
        }

        if ($user && $user->isQa()) {
            $route = $request->route();
            $name = $route ? $route->getName() : '';

            if ($name === null || !in_array($name, $this->allowedRoutes, true)) {
                abort(403, 'Unauthorized access.');
            }
        }

        return $next($request);
    }
}
