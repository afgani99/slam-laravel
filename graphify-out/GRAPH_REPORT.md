# Graph Report - /Applications/XAMPP/xamppfiles/htdocs/slam  (2026-08-02)

## Corpus Check
- cluster-only mode — file stats not available

## Summary
- 685 nodes · 1108 edges · 142 communities (119 shown, 23 thin omitted)
- Extraction: 95% EXTRACTED · 5% INFERRED · 0% AMBIGUOUS · INFERRED: 53 edges (avg confidence: 0.8)
- Token cost: 0 input · 0 output

## Graph Freshness
- Built from commit: `e771131a`
- Run `git rev-parse HEAD` and compare to check if the graph is stale.
- Run `graphify update .` after code changes (no API cost).

## Community Hubs (Navigation)
- Illuminate\Http\RedirectResponse
- User
- Ticket
- composer.json
- devDependencies
- Illuminate\Database\Eloquent\Model
- scripts
- ImportLegacySlaData
- Illuminate\Database\Eloquent\Factories\Factory
- TicketStatusController
- MysqlBackupDriver
- Illuminate\Foundation\Http\FormRequest
- DatabaseSeeder
- CidExport
- RestitutionExport
- LoginRequest
- Illuminate\View\Component
- UpdateTicketRequest
- AppServiceProvider
- PendingTicketRequest
- ResumeTicketRequest
- StoreCidRequest
- StoreTicketRequest
- ExampleTest
- app.js
- profile/edit.blade.php
- layouts.navigation
- cids/create.blade.php
- cids/edit.blade.php
- cids/show.blade.php
- gamas/index.blade.php
- gamas/show.blade.php
- tickets/create.blade.php
- tickets/edit.blade.php
- tickets/index.blade.php
- tickets/show.blade.php

## God Nodes (most connected - your core abstractions)
1. `Ticket` - 68 edges
2. `Cid` - 53 edges
3. `User` - 44 edges
4. `Controller` - 33 edges
5. `TestCase` - 30 edges
6. `Gamas` - 20 edges
7. `SlaServiceTest` - 19 edges
8. `SlaService` - 18 edges
9. `GamasController` - 15 edges
10. `ImportLegacySlaData` - 10 edges

## Surprising Connections (you probably didn't know these)
- `SlaMonthlyControllerTest` --references--> `User`  [EXTRACTED]
  tests/Feature/SlaMonthlyControllerTest.php → app/Models/User.php
- `SlaRestitutionControllerTest` --references--> `User`  [EXTRACTED]
  tests/Feature/SlaRestitutionControllerTest.php → app/Models/User.php
- `SlaServiceTest` --references--> `SlaService`  [EXTRACTED]
  tests/Feature/SlaServiceTest.php → app/Services/SlaService.php
- `ActivityLogController` --inherits--> `Controller`  [EXTRACTED]
  app/Http/Controllers/ActivityLogController.php → app/Http/Controllers/Controller.php
- `CidController` --inherits--> `Controller`  [EXTRACTED]
  app/Http/Controllers/CidController.php → app/Http/Controllers/Controller.php

## Import Cycles
- None detected.

## Communities (142 total, 23 thin omitted)

### Community 0 - "Illuminate\Http\RedirectResponse"
Cohesion: 0.05
Nodes (28): AuthenticatedSessionController, ConfirmablePasswordController, EmailVerificationNotificationController, EmailVerificationPromptController, NewPasswordController, PasswordController, PasswordResetLinkController, RegisteredUserController (+20 more)

### Community 1 - "User"
Cohesion: 0.05
Nodes (18): User, Illuminate\Foundation\Auth\User, Illuminate\Foundation\Testing\RefreshDatabase, Illuminate\Foundation\Testing\TestCase, Illuminate\Notifications\Notifiable, AuthenticationTest, EmailVerificationTest, PasswordConfirmationTest (+10 more)

### Community 2 - "Ticket"
Cohesion: 0.06
Nodes (14): CidController, DashboardController, SlaMonthlyController, SlaRestitutionController, TicketController, Cid, BelongsTo, Ticket (+6 more)

### Community 3 - "composer.json"
Cohesion: 0.05
Nodes (42): pestphp/pest-plugin, php-http/discovery, autoload, autoload-dev, psr-4, psr-4, config, allow-plugins (+34 more)

### Community 4 - "devDependencies"
Cohesion: 0.06
Nodes (30): alpinejs, autoprefixer, axios, chart.js, concurrently, laravel-vite-plugin, dependencies, chart.js (+22 more)

### Community 5 - "Illuminate\Database\Eloquent\Model"
Cohesion: 0.09
Nodes (9): ActivityLogController, ActivityLog, Setting, TicketPendingInterval, logActivity(), Illuminate\Database\Eloquent\Factories\HasFactory, Illuminate\Database\Eloquent\Model, Illuminate\Database\Eloquent\Relations\BelongsTo (+1 more)

### Community 6 - "scripts"
Cohesion: 0.08
Nodes (26): scripts, dev, post-autoload-dump, post-create-project-cmd, post-root-package-install, post-update-cmd, pre-package-uninstall, setup (+18 more)

### Community 7 - "ImportLegacySlaData"
Cohesion: 0.14
Nodes (7): CleanupLegacyTables, ExportSlaData, ImportLegacySlaData, MigrateLegacyData, Carbon, Illuminate\Console\Command, Illuminate\Support\Carbon

### Community 8 - "Illuminate\Database\Eloquent\Factories\Factory"
Cohesion: 0.18
Nodes (6): CidFactory, static, TicketFactory, static, UserFactory, Illuminate\Database\Eloquent\Factories\Factory

### Community 10 - "MysqlBackupDriver"
Cohesion: 0.20
Nodes (3): MysqlBackupDriver, SqliteBackupDriver, BackupDriverInterface

### Community 11 - "Illuminate\Foundation\Http\FormRequest"
Cohesion: 0.28
Nodes (3): ProfileUpdateRequest, UpdateCidRequest, Illuminate\Foundation\Http\FormRequest

### Community 12 - "DatabaseSeeder"
Cohesion: 0.36
Nodes (4): AdminUserSeeder, DatabaseSeeder, Illuminate\Database\Console\Seeds\WithoutModelEvents, Illuminate\Database\Seeder

### Community 16 - "Illuminate\View\Component"
Cohesion: 0.38
Nodes (3): AppLayout, GuestLayout, Illuminate\View\Component

## Knowledge Gaps
- **75 isolated node(s):** `$schema`, `name`, `type`, `description`, `laravel` (+70 more)
  These have ≤1 connection - possible missing edges or undocumented components.
- **23 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `Ticket` connect `Ticket` to `Illuminate\Http\RedirectResponse`, `User`, `Illuminate\Database\Eloquent\Model`, `ImportLegacySlaData`, `TicketStatusController`, `UpdateTicketRequest`?**
  _High betweenness centrality (0.071) - this node is a cross-community bridge._
- **Why does `Cid` connect `Ticket` to `Illuminate\Http\RedirectResponse`, `User`, `Illuminate\Database\Eloquent\Model`, `ImportLegacySlaData`, `Illuminate\Database\Eloquent\Factories\Factory`?**
  _High betweenness centrality (0.063) - this node is a cross-community bridge._
- **Why does `User` connect `User` to `Illuminate\Http\RedirectResponse`, `Ticket`, `DatabaseSeeder`, `Illuminate\Database\Eloquent\Model`?**
  _High betweenness centrality (0.050) - this node is a cross-community bridge._
- **Are the 25 inferred relationships involving `Ticket` (e.g. with `.handle()` and `.__invoke()`) actually correct?**
  _`Ticket` has 25 INFERRED edges - model-reasoned connections that need verification._
- **Are the 26 inferred relationships involving `User` (e.g. with `.store()` and `.index()`) actually correct?**
  _`User` has 26 INFERRED edges - model-reasoned connections that need verification._
- **What connects `$schema`, `name`, `type` to the rest of the system?**
  _75 weakly-connected nodes found - possible documentation gaps or missing edges._
- **Should `Illuminate\Http\RedirectResponse` be split into smaller, more focused modules?**
  _Cohesion score 0.051515151515151514 - nodes in this community are weakly interconnected._