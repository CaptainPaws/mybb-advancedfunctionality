# AGENTS.md — AdvancedFunctionality

This file is the single canonical instruction source for all coding agents working on this repository (Codex, Qwen Code, OpenCode). Do not create independently maintained copies of it and do not duplicate its full text into agent-specific files such as `QWEN.md`; agent-specific files may only reference this document.

## Project

- Repository: `CaptainPaws/mybb-advancedfunctionality`
- Platform: MyBB 1.8.41.
- Production forum runtime: PHP 8.5.12.
- Legacy server runtime: PHP 8.1 (some server workers).
- Database: MySQL 8.0.46.
- Server OS: Ubuntu 22.04 LTS.
- Development runtime may differ from production.
- The repository contains a modular plugin system with independently developed addons.
- Primary addon directory: `inc/plugins/advancedfunctionality/addons/`.

Runtime targeting:
- The primary target runtime for AdvancedFunctionality is PHP 8.5.12.
- Server workers and background processes may run PHP 8.1; code executed by such a process must be compatible with the PHP version that process actually uses.
- The PHP CLI version on a machine is not automatically the PHP version serving the forum.
- Do not impose a project-wide PHP 8.1 compatibility requirement solely because legacy workers exist.

## 1. Scope and architecture

- Work within the addon or subsystem specified by the task.
- Do not modify unrelated addons, templates, stylesheets or dependencies without a demonstrated need.
- Preserve existing integration contracts and backward compatibility.
- Use addon-level extensions and existing hooks.
- Follow established project conventions rather than introducing parallel implementations.
- Do not duplicate existing functionality when a suitable shared component or integration already exists.
- Use existing shared mechanisms when they fit the approved architecture.
- Do not perform unrelated refactoring or architectural redesign.

Without separate explicit authorization, do not:
- Modify MyBB core files.
- Change the AdvancedFunctionality architecture or addon responsibility boundaries.
- Change data storage formats.
- Create parallel implementations of existing functionality or replace existing mechanisms with custom ones.
- Change addon installation or update mechanisms.

## 2. Documentation and context

- The task specification defines the immediate scope and acceptance criteria.
- Use the approved specifications, technical documentation and implementation reports relevant to the task.
- Read explicitly referenced documents first.
- Use `docs/README.md`, `docs/MODULES.md`, and the target addon `docs/addons/<id>/README.md` plus `INTEGRATIONS.md`. Read only applicable linked contracts; historical docs remain at the immutable Git revision linked from docs/README.md.
- `docs/ROADMAP.md` is the canonical ACS/AFE/common queue. Active ATF Theme Studio retains its roadmap/progress ledger. For explicitly assigned autonomous roadmap work, complete dependency-ready tasks sequentially, record the status and continue without pausing after an intermediate commit unless actually blocked or instructed to stop. Never bypass an owner decision, manual acceptance or safety gate.
- Inspect the current implementation of affected files and direct dependencies before editing.
- Do not scan or read the entire repository by default.
- Expand investigation only when a concrete dependency, conflict or missing interface requires it.
- Reuse documented findings rather than repeating completed audits.
- Do not treat historical reports as more authoritative than subsequently approved decisions or current source code.
- If documentation and implementation disagree, report the discrepancy and resolve it only within the authorized task scope.

### Start-of-work protocol (mandatory)

Before starting any task, the agent must:
1. Review the applicable repository instructions.
2. Read the documents explicitly referenced by the task.
3. Determine the permitted change scope.
4. Check the working directory state.
5. Detect unfinished changes made by other participants.
6. Identify the acceptance criteria.
7. Identify contradictions between the task and the standing instructions.

Before editing files, briefly state:
- The current task identifier.
- The instruction files applied.
- The permitted work scope.
- Detected constraints and blocking contradictions.

A full restatement of this document before each task is not required.

If instructions are unavailable or contradictory, or the change scope is undefined, report this before making any affected change.

## 3. Implementation

- Make minimal, targeted and maintainable changes.
- Preserve public APIs, hooks, database contracts, event names and existing integrations unless the task explicitly authorizes changing them.
- Maintain compatibility with the declared MyBB and PHP targets.
- Follow existing PHP, JavaScript, CSS and SQL conventions.
- Reuse existing styling systems and shared UI components where applicable.
- Keep unrelated formatting and structural changes out of the patch.
- Do not introduce new dependencies without explicit authorization.
- Respect existing user changes and avoid destructive Git operations.

## 4. Testing and verification

Functional testing and manual acceptance are performed by the project owner.

Do not run:
- Automated or regression test suites.
- Integration or database tests.
- UI or browser tests.
- Test fixtures or test runners.
- Repository-wide linting or full-project checks.
- Unrequested performance benchmarks.

Do not create or modify tests unless explicitly requested.

Allowed lightweight integrity checks:
- `git diff --check`
- `git status --short`
- `git diff --stat`
- PHP syntax checks (`php -l`) limited to modified PHP files.
- Minimal non-executing integrity checks directly required by the change.

Do not interpret the absence of automated testing as successful functional verification.

Additional rules:
- Do not expand the set of checks on your own initiative.
- Do not create test stands, fixtures or demonstration pages without permission.
- A successful syntax check does not confirm functional correctness.
- A clean Git diff does not confirm production readiness.

## 5. Database and data safety

- Preserve existing data and schema compatibility.
- Do not perform destructive migrations or database resets.
- Do not modify live data.
- Do not introduce schema migrations unless explicitly required.
- Clearly document new migrations, dependencies and manual installation requirements.
- Never claim a migration or integration was verified on a live forum without actual evidence.

## 6. Environment

- Use the existing repository checkout.
- Do not create Git worktrees unless requested.
- Do not reinstall an already functioning runtime.
- Do not run tests during environment preparation.
- Do not attempt repeated infrastructure repairs when the cloud environment is unavailable.
- Report infrastructure failures separately from source-code failures.
- Do not modify project code to compensate for a temporary cloud environment problem.
- Do not change PHP versions, PHP-FPM configuration, system services, workers or production server settings unless a task explicitly authorizes it.

## 7. Documentation and reporting

- Update documentation only when needed to reflect the requested implementation or an explicitly required contract change.
- Do not rewrite historical reports.
- Do not modify `docs/ROADMAP.md` unless explicitly authorized.
- Do not create redundant reports or duplicate existing documentation. Update the target addon pair and affected contract; when authorized, record each task result/status in the roadmap instead of creating a per-task report. Active ATF-TS retains its existing reporting process.
- Preserve established documentation structure and naming conventions.

At completion, report concisely:
1. Implemented changes.
2. Modified files.
3. Relevant integration or compatibility considerations.
4. Integrity checks performed.
5. Items requiring manual testing.
6. Remaining limitations or blockers.

Do not claim production readiness, installed integration readiness or successful functional testing without supporting evidence.

Reporting integrity:
- Do not hide unfulfilled requirements.
- Do not claim successful implementation while blocking defects remain.
- Do not present assumptions as verified facts.
- Inability to verify is not a successful verification.
- Explicitly list deviations from the task.
- Separately list questions that require the project owner's decision.

## 8. Efficiency

- Minimize unnecessary file reads, tool calls and repeated analysis.
- Do not perform repository-wide audits unless explicitly requested.
- Do not repeatedly reread unchanged documents.
- Avoid excessive command output.
- Do not add speculative improvements outside the task.
- Do not replace implementation with extensive planning when requirements are already clear.
- Prioritize correct implementation and essential integrity checks over exhaustive investigation.

## 9. Task-specific instructions

- Individual task specifications may define additional scope, documentation, compatibility and acceptance requirements.
- Approved subsystem specifications remain authoritative for the behavior they define.
- If a task requires actions outside these standing rules, obtain explicit authorization unless already clearly granted in the task.

## 10. Technical audits

When a task is designated as an audit:
- Studying source code and documentation within the defined scope, analyzing dependencies and potential problems, and producing a report is allowed.
- Fixing discovered problems without separate permission is forbidden.
- Do not change functional code, perform unauthorized refactoring, remove presumably unused components, change database schemas or install additional dependencies.

Every reported finding must include:
- Identifier.
- Severity level.
- File path.
- Line number or component name.
- Cause description.
- Evidence or justification.
- Potential consequences.
- Recommended fix.
- Confidence level.

Separate confirmed defects from assumptions. Discovering a problem does not authorize fixing it.

## 11. Parallel work and Git safety

Codex, Qwen Code, OpenCode and the project owner may work on this repository simultaneously.

- Preserve existing user changes; do not overwrite changes made by other agents.
- Do not include unrelated changes in your own commits.
- Do not revert unfamiliar changes.
- Do not modify other participants' branches.
- Do not merge branches automatically.
- Do not switch branches without permission.

If your work overlaps unfinished work of another agent, stop changing the conflicting files and report to the project owner.

Without explicit permission, do not run:
- `git reset --hard`
- `git clean -fd`
- Force push.
- Restoration of other participants' modified files.
- Automatic rebase.
- Branch deletion.
- Other potentially destructive Git operations.

## 12. UI, CSS and SVG

For visual implementation tasks:
- Preserve approved layouts and the existing component structure unless the task changes them.
- Reuse design tokens and shared UI components.
- Respect ATF visual families and existing responsive modes.
- Preserve control functionality.
- Keep the specified dimensions, proportions, placement and visual hierarchy.

Do not:
- Change an approved composition on your own initiative.
- Replace a targeted fix with a full redesign.
- Modify components not listed in the task.
- Create an alternative styling system.
- Compensate CSS architecture problems with arbitrary offsets.
- Mask defects without removing their cause.
- Create demonstration HTML pages or temporary layouts without permission.
- Claim visual correspondence without actual verification.

For frames and decorative SVG, keep geometry, junctions, scaling, stroke widths and visual inheritance between components consistent.

Visual implementation is not accepted until the project owner's manual acceptance.

## 13. Runtime performance

Without justification, do not:
- Load addon-specific resources globally.
- Break existing conditional or lazy loading.
- Duplicate CSS or JavaScript.
- Add heavy dependencies.
- Add redundant SQL queries.
- Refetch data that is already available.
- Break existing caching mechanisms.

Account for the limited resources of the production server. Optimization must not change functional behavior beyond the task.
