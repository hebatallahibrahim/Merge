<?php

declare(strict_types=1);

namespace App\Domain\Project\Support;

/**
 * The client's lifecycle sheet ("Water Well system phase & role.xlsx"),
 * held as static data so a wizard can be shaped around it before any of
 * it is wired to real records.
 *
 * Structure follows the sheet: main phase → sub-phase → project step,
 * each step with its procedure. Responsible roles are deliberately left
 * out for now.
 *
 * The `fields` on each step are illustrative. They show what that step
 * would capture; they are not a settled data model.
 *
 * Two label typos in the sheet are corrected here ("Donar Coordination",
 * and a blank-prefixed "Monitoring").
 */
final class ProjectLifecycleBlueprint
{
    /**
     * @return list<array{
     *     key: string, label: string, icon: string, summary: string,
     *     system: string, subs: list<array<string, mixed>>
     * }>
     */
    public static function phases(): array
    {
        return [
            [
                'key' => 'pre_approval',
                'label' => 'Pre-Approval',
                'icon' => 'heroicon-o-clipboard-document-check',
                'summary' => 'From the gift arriving to an authorised go-ahead.',
                'system' => 'Today this is Donation Received → Country Assigned, plus engineering stages 1–5 (field assessment, existing sources, hydrogeological survey, feasibility gate, permits gate). Not modelled yet: stakeholder voting, the final review and approval decision, and hold management.',
                'subs' => [
                    self::sub('Registration', [
                        self::step('Water Well Donation Registration', 'Submit donation form; record donation received.', [
                            self::text('Donor name'),
                            self::num('Gift amount', prefix: '$'),
                            self::pick('Sponsorship item', ['Solar Well', 'Deep Water Well', 'Hand Pump Well']),
                            self::num('Quantity (wells)'),
                            self::date('Received on'),
                            self::text('Dedication', hint: 'e.g. In memory of …'),
                        ]),
                        self::step('Water Well Project Registration', 'Create initial project record; notify Operations.', [
                            self::text('Project ID', hint: 'Assigned automatically — one project per unit of quantity.', disabled: true, placeholder: 'e.g. PEN-SW-2026-0001'),
                            self::yes('Operations notified'),
                        ]),
                    ]),
                    self::sub('Data Collection & Validation', [
                        self::step('Water Well Project Data Collection', 'Record donation details, proposed country and location, and initial project information.', [
                            self::pick('Proposed country', ['Ghana', 'Benin', 'Pakistan', 'Afghanistan']),
                            self::text('Proposed location'),
                            self::pick('Project type', ['Solar Well', 'Deep Water Well']),
                            self::yes('Donation details validated'),
                            self::area('Initial project information'),
                        ]),
                    ]),
                    self::sub('Assessment & Feasibility', [
                        self::step('Water Well Site Assessment', 'Assign country and location; conduct field assessment; assign partner / implementer.', [
                            self::pick('Assignment method', ['Direct', 'Waiting list', 'Manager decision']),
                            self::pick('Country', ['Ghana', 'Benin', 'Pakistan', 'Afghanistan']),
                            self::text('Village / location'),
                            self::pick('Partner / implementer', ['ALDIAA Society', 'Help In Need']),
                            self::date('Field assessment date'),
                            self::file('Field assessment report'),
                        ]),
                        self::step('Water Well Technical Assessment', 'Conduct hydrogeological survey; complete technical feasibility assessment.', [
                            self::date('Survey date'),
                            self::num('Estimated depth (m)'),
                            self::num('Estimated yield (L/min)'),
                            self::pick('Feasibility result', ['Feasible', 'Feasible with conditions', 'Not feasible']),
                            self::file('Survey report'),
                        ]),
                    ]),
                    self::sub('Compliance Review', [
                        self::step('Water Well Technical & Initial Review', 'Review feasibility findings; identify required permits and approvals.', [
                            self::checks('Required permits', ['Drilling licence', 'Water-rights permit', 'Landowner consent', 'Environmental clearance']),
                            self::area('Review comments'),
                        ]),
                    ]),
                    self::sub('Stakeholder Voting', [
                        self::step('Stakeholder Voting', 'For large projects where required, open the project proposal for voting by authorised stakeholders; record eligible voters, votes, dates, comments and the consolidated outcome.', [
                            self::yes('Voting required (large project)'),
                            self::date('Voting opens'),
                            self::date('Voting closes'),
                            self::num('Eligible voters'),
                            self::num('Votes for'),
                            self::num('Votes against'),
                            self::pick('Consolidated outcome', ['Approved', 'Rejected', 'No quorum']),
                            self::area('Comments'),
                        ]),
                    ]),
                    self::sub('Review & Approval', [
                        self::step('Water Well Preliminary Approval', 'Confirm preliminary technical feasibility and identify conditions that must be met before planning.', [
                            self::yes('Preliminary feasibility confirmed'),
                            self::area('Conditions before planning'),
                        ]),
                        self::step('Water Well Initial Project Approval', 'Record the initial assessment decision and approval to proceed to detailed planning.', [
                            self::pick('Decision', ['Proceed to planning', 'Rejected']),
                            self::date('Decided on'),
                            self::text('Decided by'),
                        ]),
                        self::step('Final Review & Approval', 'Review donation and project records, site and technical assessment, compliance requirements, required permits and stakeholder voting outcome where applicable; record the authorised approval, rejection or return-for-correction decision.', [
                            self::checks('Reviewed', ['Donation and project records', 'Site and technical assessment', 'Compliance requirements', 'Required permits', 'Stakeholder voting outcome'], full: true),
                            self::pick('Decision', ['Approve', 'Reject', 'Return for correction']),
                            self::text('Authorised by'),
                            self::area('Decision notes'),
                        ]),
                    ]),
                    self::hold(
                        'Pre-approval hold',
                        ['Missing donation information', 'Missing project information', 'Incomplete site details', 'Pending government documents', 'Pending permits', 'Technical assessment issue'],
                        ['Record Pre-Approval Hold', 'Record missing donation or project information, incomplete site details, pending government documents, permits or technical assessment issues preventing pre-approval.'],
                        'Assign the responsible user and document the required correction, follow-up owner and target resolution date.',
                        'Verify the missing information, permit or assessment issue has been resolved, record evidence and obtain authorised approval to resume.',
                    ),
                ],
            ],

            [
                'key' => 'planning',
                'label' => 'Planning',
                'icon' => 'heroicon-o-calendar-days',
                'summary' => 'Design, permits, funding, contract and partner readiness.',
                'system' => 'Today this is Implementer Assigned → Contracted, preliminary design (engineering stage 6), funding status ("ready for execution" at the 70% threshold) and contract signing. Not modelled yet: the execution-readiness approval and planning blockers.',
                'subs' => [
                    self::sub('Programme / Project Setup', [
                        self::step('Water Well Project Scope Setup', 'Confirm project scope, country, location and implementing partner.', [
                            self::pick('Country', ['Ghana', 'Benin', 'Pakistan', 'Afghanistan']),
                            self::text('Location'),
                            self::pick('Implementing partner', ['ALDIAA Society', 'Help In Need']),
                            self::area('Scope summary'),
                        ]),
                        self::step('Water Well Project Planning Setup', 'Set up project planning records and execution requirements.', [
                            self::date('Planned start'),
                            self::date('Target completion'),
                            self::area('Execution requirements'),
                        ]),
                    ]),
                    self::sub('Programme Enrollment', [
                        self::step('Water Well Project Preparation', 'Prepare the project for technical, contractual and funding planning.', [
                            self::checks('Prepared for', ['Technical planning', 'Contract planning', 'Funding planning']),
                            self::text('Preparation lead'),
                        ]),
                    ]),
                    self::sub('Technical & Resource Planning', [
                        self::step('Water Well Technical Planning', 'Prepare preliminary design; define technical requirements.', [
                            self::pick('Pump type', ['Solar', 'Hand pump', 'Electric']),
                            self::num('Planned depth (m)'),
                            self::file('Preliminary design'),
                            self::area('Technical requirements'),
                        ]),
                        self::step('Water Well Permit & Approval Planning', 'Identify and obtain required permits and approvals.', [
                            self::pick('Permit status', ['Not required', 'To apply', 'Applied', 'Obtained']),
                            self::date('Applied on'),
                            self::date('Obtained on'),
                            self::file('Permit documents'),
                        ]),
                    ]),
                    self::sub('Funding Planning', [
                        self::step('Water Well Funding Confirmation', 'Review funding requirements; confirm project funding and allocation.', [
                            self::num('Funding required', prefix: '$'),
                            self::num('Funds received', prefix: '$'),
                            self::pick('Funding status', ['Not funded', 'Partially funded', 'Ready for execution', 'Fully funded']),
                            self::area('Allocation notes'),
                        ]),
                    ]),
                    self::sub('Partner & Contract Management', [
                        self::step('Water Well Contract Preparation', 'Prepare contract and agreement; complete review and signing.', [
                            self::pick('Partner', ['ALDIAA Society', 'Help In Need']),
                            self::num('Contracted price', prefix: '$'),
                            self::date('Sent for signing'),
                            self::date('Signed on'),
                            self::file('Signed contract'),
                            self::text('Plaque details'),
                        ]),
                    ]),
                    self::sub('Beneficiary / Resource Allocation', [
                        self::step('Water Well Resource Allocation', 'Confirm implementing partner, funding allocation, execution team and resource readiness.', [
                            self::yes('Implementing partner confirmed'),
                            self::yes('Funding allocated'),
                            self::yes('Execution team assigned'),
                            self::yes('Resources ready'),
                        ]),
                        self::step('Water Well Implementer Allocation', 'Confirm partner / implementer and required execution resources.', [
                            self::pick('Partner / implementer', ['ALDIAA Society', 'Help In Need']),
                            self::area('Execution resources'),
                        ]),
                    ]),
                    self::sub('Readiness & Approval', [
                        self::step('Water Well Execution Readiness Approval', 'Complete preliminary design, permits, funding confirmation, contract and project approval; confirm readiness for execution.', [
                            self::checks('Confirmed', ['Preliminary design', 'Permits', 'Funding confirmation', 'Contract', 'Project approval'], full: true),
                            self::pick('Decision', ['Ready for execution', 'Not ready']),
                            self::date('Decided on'),
                        ]),
                    ]),
                    self::hold(
                        'Planning blocker',
                        ['Land or site access', 'Government permits', 'Design approval', 'Funding confirmation', 'Contract', 'Implementer readiness'],
                        ['Record Planning Blocker', 'Record pending land or site access, government permits, design approval, funding confirmation, contract or implementer readiness issues.'],
                        'Assign the responsible user and document corrective actions and follow-up dates.',
                        'Verify the blocker has been resolved and obtain the required approval to continue planning.',
                    ),
                ],
            ],

            [
                'key' => 'ongoing',
                'label' => 'Ongoing',
                'icon' => 'heroicon-o-wrench-screwdriver',
                'summary' => 'Drilling, construction, monitoring, money and donor reporting.',
                'system' => 'Today this is Drilling → Construction, engineering stages 7–13 (drilling through testing and commissioning), payments in and out, reports, and pushing updates to Virtuous. Not modelled yet: monitoring, financial and donor reporting as explicit steps, and operational holds.',
                'subs' => [
                    self::sub('Implementation', [
                        self::step('Water Well Drilling Implementation', 'Mobilise drilling team; carry out drilling; maintain drilling records and upload documentation.', [
                            self::date('Team mobilised'),
                            self::date('Drilling completed'),
                            self::num('Actual depth (m)'),
                            self::num('Water struck at (m)'),
                            self::file('Drilling log'),
                            self::file('Photographs'),
                        ]),
                        self::step('Water Well Testing & Construction Implementation', 'Conduct pumping test and water quality testing; complete technical review; approve final design; carry out construction and commissioning.', [
                            self::num('Pumping test yield (L/min)'),
                            self::pick('Water quality result', ['Pass', 'Pass with treatment', 'Fail']),
                            self::date('Technical review completed'),
                            self::yes('Final design approved'),
                            self::date('Construction started'),
                            self::date('Commissioned on'),
                        ]),
                    ]),
                    self::sub('Field Operations & Monitoring', [
                        self::step('Water Well Field Monitoring', 'Record site observations, implementation progress, technical milestones and supporting evidence.', [
                            self::date('Visit date'),
                            self::num('Progress (%)'),
                            self::area('Site observations'),
                            self::file('Evidence', full: true),
                        ]),
                    ]),
                    self::sub('Financial Management', [
                        self::step('Water Well Financial Tracking', 'Track project funding, allocations, expenditure, commitments and supporting financial documentation.', [
                            self::num('Funding', prefix: '$'),
                            self::num('Allocated', prefix: '$'),
                            self::num('Expenditure to date', prefix: '$'),
                            self::num('Commitments', prefix: '$'),
                            self::file('Supporting documents', full: true),
                        ]),
                    ]),
                    self::sub('Financial Reporting', [
                        self::step('Water Well Financial Progress Reporting', 'Monitor expenditure against approved funding; maintain financial records and supporting evidence.', [
                            self::num('Approved funding', prefix: '$'),
                            self::num('Spent to date', prefix: '$'),
                            self::pick('Reporting period', ['Monthly', 'Quarterly', 'Milestone']),
                            self::file('Financial report'),
                        ]),
                    ]),
                    self::sub('Progress & Impact Reporting', [
                        self::step('Water Well Donor & Impact Reporting', 'Monitor project milestones and technical progress; prepare donor updates and impact reporting.', [
                            self::area('Milestones reached'),
                            self::num('People expected to benefit'),
                            self::pick('Report status', ['Draft', 'In review', 'Approved for donor']),
                            self::file('Impact report'),
                        ]),
                    ]),
                    self::sub('Monitoring', [
                        self::step('Water Well Project Status Monitoring', 'Monitor permits, contract, implementer, testing, construction, commissioning and outstanding project issues.', [
                            self::checks('On track', ['Permits', 'Contract', 'Implementer', 'Testing', 'Construction', 'Commissioning'], full: true),
                            self::area('Outstanding issues'),
                        ]),
                    ]),
                    self::sub('Donor Coordination', [
                        self::step('Water Well Donor Communication', 'Coordinate donor updates and approved project impact information.', [
                            self::pick('Update type', ['Progress update', 'Completion notice', 'Impact report']),
                            self::yes('Approved for sharing with donor'),
                            self::date('Sent on'),
                            self::area('Message'),
                        ]),
                    ]),
                    self::sub('Data Management & Version Control', [
                        self::step('Water Well Project Record Updates', 'Update project records with approved implementation, technical, financial and reporting information.', [
                            self::yes('Update approved'),
                            self::yes('Pushed to Virtuous', hint: 'Done automatically by the system.'),
                            self::date('Last synced'),
                        ]),
                    ]),
                    self::hold(
                        'Operational hold',
                        ['Government authorities', 'Permit delay', 'Site access restriction', 'Contractor issue', 'Drilling failure', 'Testing failure', 'Construction or quality issue', 'Funding constraint'],
                        ['Record Operational Hold', 'Record interruption caused by government authorities, permit delays, site access restrictions, contractor issues, drilling or testing failures, construction, quality or funding constraints.'],
                        'Assign the responsible user and document corrective actions, escalation requirements and follow-up dates.',
                        'Verify resolution, retain supporting evidence and obtain authorised approval before restarting the affected project activity.',
                    ),
                ],
            ],

            [
                'key' => 'completed',
                'label' => 'Completed',
                'icon' => 'heroicon-o-check-badge',
                'summary' => 'Technical acceptance, handover, reconciliation and final report.',
                'system' => 'Today this is the Inauguration stage, with technical acceptance and handover (engineering stages 14–15) recorded as outcomes. Not modelled yet: final financial reconciliation and completion holds.',
                'subs' => [
                    self::sub('Completion Verification', [
                        self::step('Water Well Technical Completion', 'Complete commissioning checks and technical acceptance; verify technical deliverables.', [
                            self::yes('Commissioning checks complete'),
                            self::date('Technical acceptance date'),
                            self::text('Accepted by'),
                            self::checks('Deliverables verified', ['As-built drawings', 'Pumping test results', 'Water quality results', 'Photographs'], full: true),
                        ]),
                    ]),
                    self::sub('Handover & Delivery Verification', [
                        self::step('Water Well Handover Completion', 'Prepare handover documentation; complete handover and inauguration.', [
                            self::date('Handover date'),
                            self::date('Inauguration date'),
                            self::text('Community representative'),
                            self::file('Handover documents'),
                            self::file('Inauguration photographs'),
                        ]),
                    ]),
                    self::sub('Financial Reconciliation', [
                        self::step('Water Well Final Financial Reconciliation', 'Complete final project financial reconciliation and verify supporting evidence.', [
                            self::num('Total funds received', prefix: '$'),
                            self::num('Total spent', prefix: '$'),
                            self::num('Balance', prefix: '$'),
                            self::yes('Reconciliation verified'),
                            self::file('Receipts and evidence', full: true),
                        ]),
                    ]),
                    self::sub('Final Reporting', [
                        self::step('Water Well Final Project Reporting', 'Prepare final project report and supporting documentation; verify project deliverables and completion evidence.', [
                            self::file('Final project report'),
                            self::date('Report date'),
                            self::checks('Completion evidence verified', ['Deliverables', 'Handover evidence', 'Financial records'], full: true),
                        ]),
                    ]),
                    self::hold(
                        'Completion blocker',
                        ['Incomplete technical testing', 'Incomplete commissioning', 'Technical acceptance missing', 'Handover evidence missing', 'Inauguration documents missing', 'Final financial records incomplete'],
                        ['Record Completion Blocker', 'Record incomplete technical testing, commissioning, technical acceptance, handover evidence, inauguration documentation or final financial records.'],
                        'Assign the responsible user and document the outstanding completion actions.',
                        'Verify technical, handover and financial requirements are complete before proceeding to closure review.',
                    ),
                ],
            ],

            [
                'key' => 'closed',
                'label' => 'Closed',
                'icon' => 'heroicon-o-lock-closed',
                'summary' => 'A last review, then an authorised closure.',
                'system' => 'Today this is the Closed stage; the rule that technical acceptance and handover must be recorded first already exists. Not modelled yet: a separate closure review, an explicit closure approval, and closure blockers.',
                'subs' => [
                    self::sub('Closure Review', [
                        self::step('Water Well Project Closure Review', 'Verify technical acceptance, handover records, final report and financial reconciliation.', [
                            self::checks('Verified', ['Technical acceptance', 'Handover records', 'Final report', 'Financial reconciliation'], full: true),
                            self::area('Review notes'),
                        ]),
                    ]),
                    self::sub('Closure Approval', [
                        self::step('Water Well Project Closure Approval', 'Approve project closure after handover, reporting and financial reconciliation.', [
                            self::pick('Decision', ['Approve closure', 'Return to review']),
                            self::date('Closed on'),
                            self::text('Approved by'),
                        ]),
                    ]),
                    self::hold(
                        'Closure blocker',
                        ['Technical acceptance missing', 'Handover documents missing', 'Final report missing', 'Financial reconciliation missing', 'Approval pending'],
                        ['Record Closure Blocker', 'Record missing technical acceptance, handover documents, final report, financial reconciliation, approvals or required records preventing project closure.'],
                        'Assign the responsible user and document the remaining closure actions.',
                        'Verify the closure requirements are complete and return the project to the authorised closure review.',
                    ),
                ],
            ],

            [
                'key' => 'archived',
                'label' => 'Archived',
                'icon' => 'heroicon-o-archive-box',
                'summary' => 'Retain the records and lock the project.',
                'system' => 'No equivalent today — a closed project simply stays as it is. Archiving would be a new final stage.',
                'subs' => [
                    self::sub('Records Management', [
                        self::step('Water Well Project Records Archiving', 'Archive final project report, survey, drilling and testing records, technical acceptance, financial reconciliation, handover evidence and donor impact reports.', [
                            self::checks('Archived', ['Final project report', 'Survey', 'Drilling and testing records', 'Technical acceptance', 'Financial reconciliation', 'Handover evidence', 'Donor impact reports'], full: true),
                            self::date('Archived on'),
                            self::text('Archive reference'),
                            self::yes('Project locked (read-only)'),
                        ]),
                    ]),
                ],
            ],
        ];
    }

    /**
     * Total number of project steps across every phase.
     */
    public static function stepCount(): int
    {
        return collect(self::phases())
            ->flatMap(fn (array $phase): array => $phase['subs'])
            ->sum(fn (array $sub): int => count($sub['steps']));
    }

    // ---- structure helpers ------------------------------------------------

    private static function sub(string $label, array $steps): array
    {
        return ['label' => $label, 'kind' => 'normal', 'steps' => $steps];
    }

    private static function step(string $name, string $procedure, array $fields): array
    {
        return ['name' => $name, 'procedure' => $procedure, 'fields' => $fields];
    }

    /**
     * Every phase ends with the same three-part loop: record the hold,
     * give it an owner, verify and resume. Only the wording and the
     * likely reasons differ.
     *
     * @param  list<string>  $reasons
     * @param  array{0: string, 1: string}  $record
     */
    private static function hold(string $toggle, array $reasons, array $record, string $assign, string $verify): array
    {
        return [
            'label' => 'Issue & Hold Management',
            'kind' => 'hold',
            'toggle' => $toggle,
            'steps' => [
                self::step($record[0], $record[1], [
                    self::pick('Reason', $reasons),
                    self::date('Raised on'),
                    self::area('Details'),
                ]),
                self::step('Assign Owner & Corrective Action', $assign, [
                    self::text('Responsible user'),
                    self::date('Target resolution date'),
                    self::area('Corrective action'),
                ]),
                self::step('Verify Resolution & Resume', $verify, [
                    self::yes('Resolution verified'),
                    self::text('Approved to resume by'),
                    self::date('Resumed on'),
                    self::file('Evidence'),
                ]),
            ],
        ];
    }

    // ---- field helpers ----------------------------------------------------

    private static function text(string $label, ?string $hint = null, bool $disabled = false, ?string $placeholder = null): array
    {
        return compact('label', 'hint', 'disabled', 'placeholder') + ['type' => 'text'];
    }

    private static function area(string $label): array
    {
        return ['type' => 'area', 'label' => $label, 'full' => true];
    }

    private static function date(string $label): array
    {
        return ['type' => 'date', 'label' => $label];
    }

    private static function num(string $label, ?string $prefix = null): array
    {
        return ['type' => 'num', 'label' => $label, 'prefix' => $prefix];
    }

    /** @param  list<string>  $options */
    private static function pick(string $label, array $options): array
    {
        return ['type' => 'pick', 'label' => $label, 'options' => $options];
    }

    private static function yes(string $label, ?string $hint = null): array
    {
        return ['type' => 'yes', 'label' => $label, 'hint' => $hint];
    }

    private static function file(string $label, bool $full = false): array
    {
        return ['type' => 'file', 'label' => $label, 'full' => $full];
    }

    /** @param  list<string>  $options */
    private static function checks(string $label, array $options, bool $full = false): array
    {
        return ['type' => 'checks', 'label' => $label, 'options' => $options, 'full' => $full];
    }
}
