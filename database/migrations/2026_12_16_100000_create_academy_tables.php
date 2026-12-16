<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The academy's data model, as written in the business spec (ERD).
 *
 * Naming: the spec's "sessions" table is called `halaqas` here, because Laravel
 * already keeps its own login sessions in a table named `sessions`.
 */
return new class extends Migration
{
    public function up(): void
    {
        // a guardian follows one or more students; the same person can be a student too
        Schema::create('guardian_student', function (Blueprint $table) {
            $table->id();
            $table->foreignId('guardian_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['guardian_id', 'student_id']);
        });

        // which admin is responsible for which teacher, and since when
        Schema::create('admin_teacher_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_id')->constrained('users');
            $table->foreignId('teacher_id')->constrained('users');
            $table->timestamp('starts_at');
            $table->timestamp('ends_at')->nullable();   // null = current
            $table->foreignId('assigned_by')->nullable()->constrained('users');
            $table->timestamps();
            $table->index(['teacher_id', 'ends_at']);
        });

        // applications coming from outside: students/guardians and teachers
        Schema::create('registration_requests', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 12)->unique();        // S-12345 / T-12345
            $table->string('type', 10);                       // student | teacher
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete(); // the applicant / account owner
            $table->string('status', 20)->default('pending')->index(); // pending | approved | rejected | needs_info
            $table->json('payload');                          // everything the form asked, as sent
            $table->foreignId('reviewed_by')->nullable()->constrained('users');
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamps();
        });

        Schema::create('registration_request_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('registration_request_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);                       // recitation | ijazah
            $table->string('disk', 20)->default('local');
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 100)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->timestamps();
        });

        // the council: a fixed group (teacher + students + schedule); individual or group
        Schema::create('councils', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('type', 10);                       // individual | group
            $table->foreignId('teacher_id')->constrained('users');
            $table->foreignId('created_by')->constrained('users');
            $table->date('starts_at');
            $table->date('ends_at')->nullable();
            $table->json('weekly_slots');                     // [{day: 6, time: "18:00", duration: 60}]
            $table->string('status', 20)->default('active');  // active | paused | ended
            $table->timestamps();
        });

        Schema::create('council_student', function (Blueprint $table) {
            $table->id();
            $table->foreignId('council_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('users');
            $table->timestamp('billable_since')->nullable();  // set by the first halaqa attended
            $table->timestamps();
            $table->unique(['council_id', 'student_id']);
        });

        // a batch = a number of halaqas, generated on the council's fixed days; paid outside the platform
        Schema::create('batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('council_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('sessions_count');
            $table->string('status', 20)->default('pending'); // pending | confirmed | finished
            $table->foreignId('confirmed_by')->nullable()->constrained('users');
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('renewal_alerted_at')->nullable();
            $table->timestamps();
        });

        // a halaqa: one scheduled sitting inside a council
        Schema::create('halaqas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('council_id')->constrained()->cascadeOnDelete();
            $table->foreignId('batch_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('scheduled_at')->index();
            $table->unsignedSmallInteger('duration_minutes');  // the scheduled length the teacher is paid for
            // scheduled | held | not_held | teacher_absent | postponed | cancelled
            $table->string('status', 20)->default('scheduled')->index();
            $table->boolean('is_makeup')->default(false);
            $table->foreignId('rescheduled_from_id')->nullable()->constrained('halaqas')->nullOnDelete();
            $table->foreignId('reported_by')->nullable()->constrained('users');
            $table->timestamp('reported_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->timestamp('approved_at')->nullable();
            $table->boolean('auto_approved')->default(false);
            $table->timestamp('unreported_alerted_at')->nullable();
            $table->boolean('locked')->default(false);         // inside a settled teacher account
            $table->timestamps();
        });

        // one row per student per halaqa: attendance + the teacher's report
        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('halaqa_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('users');
            $table->string('status', 20);                      // present | absent | excused
            $table->unsignedSmallInteger('new_from_surah')->nullable();
            $table->unsignedSmallInteger('new_from_ayah')->nullable();
            $table->unsignedSmallInteger('new_to_surah')->nullable();
            $table->unsignedSmallInteger('new_to_ayah')->nullable();
            $table->unsignedSmallInteger('review_from_surah')->nullable();
            $table->unsignedSmallInteger('review_from_ayah')->nullable();
            $table->unsignedSmallInteger('review_to_surah')->nullable();
            $table->unsignedSmallInteger('review_to_ayah')->nullable();
            $table->string('rating', 20)->nullable();          // excellent | very_good | good | repeat
            $table->text('note')->nullable();
            $table->timestamps();
            $table->unique(['halaqa_id', 'student_id']);
        });

        Schema::create('postponement_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('halaqa_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('users');
            $table->foreignId('requested_by')->constrained('users'); // student or guardian
            $table->text('reason');
            $table->string('status', 20)->default('pending')->index(); // pending | accepted | rejected
            $table->foreignId('decided_by')->nullable()->constrained('users');
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('escalated_at')->nullable();      // 2 hours before the halaqa, if still pending
            $table->foreignId('new_halaqa_id')->nullable()->constrained('halaqas')->nullOnDelete();
            $table->timestamps();
        });

        // the teacher's money: earnings from approved halaqas, adjustments, settlements, payouts
        Schema::create('teacher_ledger', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained('users');
            $table->string('type', 20);                         // halaqa | adjustment | payout
            $table->decimal('amount', 10, 2);
            $table->decimal('minutes', 8, 2)->nullable();
            $table->string('state', 20)->default('current')->index(); // current | settled | paid
            $table->foreignId('halaqa_id')->nullable()->constrained()->nullOnDelete();
            $table->text('reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamp('settled_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users');
            $table->string('action', 40);
            $table->string('subject_type');
            $table->unsignedBigInteger('subject_id');
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        foreach (['audit_logs', 'teacher_ledger', 'postponement_requests', 'attendances', 'halaqas', 'batches',
            'council_student', 'councils', 'registration_request_files', 'registration_requests',
            'admin_teacher_assignments', 'guardian_student'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
