<?php

declare(strict_types=1);

use App\Enums\UserRole;

/*
 * Settings that are known to be provisional.
 *
 * Everything here is a working default chosen so the system runs, not a
 * decision taken by the client. Each entry notes what still needs
 * confirming. Kept in one file so the real answers can be dropped in
 * without hunting through the code.
 */

return [

    /*
     * The share of the contract value that must be collected before
     * execution may begin.
     *
     * OPEN: measured against the gross contract value, or net of
     * processing fees? The workflow document raises this and leaves it
     * open. Gross is assumed here because it is the figure both sides
     * signed.
     */
    'execution_threshold' => 0.70,
    'execution_threshold_basis' => 'gross_contract_value',

    /*
     * Installment percentages paid to the partner.
     */
    'installments' => [
        'first' => 70,
        'final' => 30,
    ],

    /*
     * Who may sign off each engineering approval gate, as the ticks a new
     * staff member of each role starts with. Since 29 November 2026 the
     * ticks on each person (Staff screen) decide; this only fills them in
     * (StaffPermission::defaultsFor). Administrators can approve anything.
     *
     * Engineering is set for the technical gates and Operations shares
     * permits and closure, which matches how the documents describe the
     * work.
     */
    'gate_approvers' => [
        'feasibility_decision' => [UserRole::Engineering],
        'permits_and_approvals' => [UserRole::Engineering, UserRole::Operations],
        'post_drilling_review' => [UserRole::Engineering],
        'technical_acceptance' => [UserRole::Engineering],
        'engineering_closure' => [UserRole::Engineering, UserRole::Operations],
    ],

    /*
     * Who may reopen an archived project, as the tick a new staff member
     * starts with (the tick on each person decides).
     *
     * The client's workbook asks for "logged authorization" without
     * naming who gives it. Administrators only by default, as the
     * narrowest reading; others can be ticked on the Staff screen.
     */
    'archive_reopen_roles' => [UserRole::Administrator],

    /*
     * Who starts out ticked for "Run reports and save drafts" on the Staff
     * screen. Finance, from the client's Finance workflow (28 November
     * 2026, step 8: "Access financial & project reports"). Anyone else is
     * ticked by hand.
     */
    'report_roles' => [UserRole::Finance],

    /*
     * Target days a well may spend at a lifecycle step before it counts
     * as delayed (Unified Program Lifecycle, 1 December 2026), by step
     * key (see App\Domain\Lifecycle\Support\WaterWellSteps), e.g.
     * 'ww_contract_readiness' => 14. The client has not set them yet: a
     * step with no target is never delayed, and its time is still kept.
     */
    'lifecycle_target_days' => [],

    /*
     * How many days ahead a stage's target date counts as "due soon" in
     * the daily alerts. The workbook asks for due-soon alerts without
     * giving the window; a week until the client says otherwise.
     */
    'due_soon_days' => 7,

    /*
     * How far spending may run beyond the approved budget before Finance
     * must explain it when reconciling. The workbook asks for "a variance
     * threshold requiring explanation" without setting it: 10% until the
     * client does.
     */
    'variance_threshold' => 0.10,

    /*
     * Who decides a change request, by its type. The workbook says
     * "approver based on policy/threshold" and leaves the policy to
     * Leadership. Like the gates above, these are now the ticks a new
     * staff member starts with; the ticks on each person decide.
     * Administrators decide any.
     */
    /*
     * When a closed well's post-handover visits fall due, in months from
     * its handover. The workbook suggests "3 or 6 months, policy-defined";
     * 6 and 12 until the client sets the policy.
     */
    'follow_up_months' => [6, 12],

    /*
     * Days after closing by which the final project report and the donor
     * impact report are due. The workbook asks for due dates without
     * setting them: provisional until the client does.
     */
    'report_due_days' => [
        'final' => 30,
        'donor_impact' => 60,
    ],

    'change_approvers' => [
        'design' => [UserRole::Engineering],
        'project_type' => [UserRole::Engineering],
        'cost' => [UserRole::Finance],
        'site' => [UserRole::Operations],
        'scope' => [UserRole::Operations],
        'schedule' => [UserRole::Operations],
        'partner' => [UserRole::Operations],
        'other' => [UserRole::Operations],
    ],

    /*
     * Where completion media is uploaded, per the partner agreements.
     */
    'media_upload_url' => env('WMS_MEDIA_UPLOAD_URL'),

    /*
     * The Donations page's Testing menu (send and remove test donations).
     *
     * OPEN: whether the live site should offer it at all. Off in
     * production unless WMS_TEST_TOOLS=true, so a stray click on the live
     * site cannot add or delete records.
     */
    'test_tools' => (bool) env('WMS_TEST_TOOLS', env('APP_ENV') !== 'production'),

    /*
     * The agreement for each well, printed and accepted by the partner
     * (6 November 2026).
     *
     * OPEN: the client's own wording. These clauses are a plain starting
     * point; replace them with the text the charity's agreements use.
     */
    'agreement' => [
        'charity' => env('WMS_AGREEMENT_CHARITY', 'Baitulmaal'),
        'title' => 'Well Construction Agreement',
        'terms' => [
            'The Partner will build the well to the specifications above, at the location above, within the term above.',
            'The price above is fixed for this well and covers all labour, materials, transport and permits unless stated otherwise in the specifications.',
            'Payment is made in instalments as the work is approved. Each instalment is recorded in the Water Management System.',
            'The Partner will hand in the photographs, documents and forms each stage asks for in the Water Management System. A stage counts as done once the Charity approves it.',
            'Any change to the specifications, price or term needs the Charity\'s written approval and, once made in the system, the Partner\'s acceptance again.',
            'The plaque, where there is one, carries the wording above exactly.',
            'The Partner will tell the Charity at once of anything that delays the work or puts the term at risk.',
        ],
    ],

];
