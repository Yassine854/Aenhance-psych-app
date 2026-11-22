<?php

// Isolated integration checks: never connects to the configured application database.
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'session.driver' => 'array']);
Illuminate\Support\Facades\DB::purge('sqlite');
$db = Illuminate\Support\Facades\DB::connection();
$schema = $db->getSchemaBuilder();
$schema->create('users', function ($t) { $t->id(); $t->string('name'); $t->string('role'); });
$schema->create('appointments', function ($t) { $t->id(); $t->integer('patient_id'); $t->integer('psychologist_id'); $t->string('booking_for')->default('self'); });
$schema->create('patient_profiles', function ($t) { $t->id(); $t->integer('user_id'); $t->string('first_name'); $t->string('last_name'); $t->date('date_of_birth')->nullable(); $t->string('gender')->nullable(); $t->string('profile_image_url')->nullable(); });
$schema->create('appointment_beneficiaries', function ($t) { $t->id(); $t->integer('appointment_id'); $t->string('first_name'); $t->string('last_name'); $t->date('date_of_birth'); $t->string('gender')->nullable(); });
$schema->create('appointment_sessions', function ($t) { $t->id(); $t->integer('appointment_id'); $t->dateTime('started_at')->nullable(); $t->dateTime('ended_at')->nullable(); $t->dateTime('patient_joined_at')->nullable(); $t->dateTime('psychologist_joined_at')->nullable(); $t->integer('duration_minutes')->nullable(); });
$schema->create('appointment_session_notes', function ($t) { $t->id(); $t->integer('appointment_session_id'); $t->integer('patient_id'); $t->integer('psychologist_id'); $t->dateTime('session_date'); $t->text('subjective'); });
(require __DIR__.'/../database/migrations/2026_11_13_000001_create_patient_dossiers_table.php')->up();
(require __DIR__.'/../database/migrations/2026_11_13_000002_scope_patient_dossiers_to_consultation_recipient.php')->up();
(require __DIR__.'/../database/migrations/2026_11_13_000003_track_current_patient_dossier_revision.php')->up();
$db->table('users')->insert([['id'=>1,'name'=>'Psychologist','role'=>'PSYCHOLOGIST'],['id'=>2,'name'=>'Patient','role'=>'PATIENT'],['id'=>3,'name'=>'Other psychologist','role'=>'PSYCHOLOGIST'],['id'=>4,'name'=>'Other patient','role'=>'PATIENT']]);
$db->table('appointments')->insert([['patient_id'=>2,'psychologist_id'=>1],['patient_id'=>2,'psychologist_id'=>3]]);
$db->table('patient_profiles')->insert(['user_id'=>2,'first_name'=>'Mounir','last_name'=>'Ben Ali','date_of_birth'=>'1999-01-01']);
$controller = new App\Http\Controllers\Psychologist\PatientDossierController;
function requestFor(int $user, array $payload = []): Illuminate\Http\Request {
    $request = Illuminate\Http\Request::create('/dossier', 'PUT', $payload);
    $request->setUserResolver(fn () => App\Models\User::find($user));
    return $request;
}
function check($condition, $message) { if (! $condition) throw new RuntimeException($message); }
function rejected(callable $call, int $status) {
    try { $call(); } catch (Illuminate\Validation\ValidationException $e) { check($status === 422, $e->getMessage()); return; }
    catch (Illuminate\Database\Eloquent\ModelNotFoundException $e) { check($status === 404, $e->getMessage()); return; }
    catch (Symfony\Component\HttpKernel\Exception\HttpException $e) { check($e->getStatusCode() === $status, $e->getMessage()); return; }
    throw new RuntimeException('Expected rejection '.$status);
}
$payload = ['version'=>0,'status'=>'saved','content'=>['sections'=>[
    2=>['request'=>'Confidential clinical narrative', 'reasons'=>['Anxiety / Stress', 'Family difficulties'], 'reasons_other'=>null],
    12=>['goals'=>[['goal'=>'Document treatment goals', 'baseline'=>null]]],
],'followups'=>[]]];
rejected(fn () => $controller->show(requestFor(2), 2), 403);
rejected(fn () => $controller->save(requestFor(1, $payload), 4), 403);
$result = $controller->save(requestFor(1, $payload), 2)->getData(true);
check($result['dossier']['version'] === 1, 'First save increments version.');
check($controller->revision(requestFor(1), 2, $result['history'][0]['id'])->getData(true)['content'] === $payload['content'], 'Selected reasons and other answers are saved together when optional fields are blank.');
check(! str_contains($db->table('patient_dossiers')->value('content'), 'Confidential'), 'Clinical contents must be encrypted at rest.');
check(! str_contains($db->table('patient_dossier_revisions')->value('content'), 'Confidential'), 'Revision contents must be encrypted at rest.');
check($controller->show(requestFor(3), 2)->getData(true)['dossier'] === null, 'Shared patients must not expose another psychologist dossier.');
rejected(fn () => $controller->revision(requestFor(3), 2, $result['history'][0]['id']), 404);
rejected(fn () => $controller->save(requestFor(1, $payload), 2), 409);
$payload['version'] = 1;
$unchanged = $payload;
$unchanged['content']['sections'][1] = [];
$same = $controller->save(requestFor(1, $unchanged), 2)->getData(true);
check($same['dossier'] === $result['dossier'] && count($same['history']) === 1, 'An unchanged save with an empty section creates no revision.');
$payload['content']['sections'][6] = ['substances'=>['No use reported','Alcohol']];
rejected(fn () => $controller->save(requestFor(1, $payload), 2), 422);
unset($payload['content']['sections'][6]);
$payload['status'] = 'signed';
rejected(fn () => $controller->save(requestFor(1, $payload), 2), 422);
// Complete all structured choices with explicit non-assessment where offered.
$content = ['sections'=>[], 'followups'=>[]];
$definitions = json_decode(file_get_contents(__DIR__.'/../resources/dossier-schema.json'), true);
foreach (array_slice($definitions, 0, 12) as $section) {
    $answers = [];
    foreach ($section['fields'] as $field) {
        if ($field['when']) continue;
        if (in_array($field['type'], ['select','multi'])) {
            $choice = in_array('Not assessed', $field['options']) && $section['id'] !== 8 ? 'Not assessed' : $field['options'][0];
            $answers[$field['id']] = $field['type'] === 'multi' ? [$choice] : $choice;
        }
    }
    $content['sections'][$section['id']] = $answers;
}
$content['sections'][1]['mode'] = 'Online';
$content['sections'][1]['remote_checks'] = ['Privacy sufficiently ensured'];
$content['sections'][8]['risk_notes'] = 'Assessed; rationale and follow-up recorded.';
$followup = ['session_date' => '2026-11-15T14:30', 'session_notes' => 'Completed follow-up narrative'];
foreach ($definitions[12]['fields'] as $field) {
    if (! $field['when'] && in_array($field['type'], ['select', 'multi'], true)) {
        $followup[$field['id']] = $field['type'] === 'multi' ? [$field['options'][0]] : $field['options'][0];
    }
}
$content['followups'][] = $followup;
$payload['content'] = $content;
$signed = $controller->save(requestFor(1, $payload), 2)->getData(true);
check($signed['dossier']['status'] === 'signed' && $signed['dossier']['signed_at'], 'Signing succeeds with a partial consultation checklist and an empty online follow-up checklist.');
$payload['version'] = 2; $payload['status'] = 'saved';
$same = $controller->save(requestFor(1, $payload), 2)->getData(true);
check($same['dossier'] === $signed['dossier'] && count($same['history']) === 2, 'An unchanged save preserves the signed record without an amendment.');
$payload['content']['sections'][2]['request'] = 'Corrected clinical narrative';
rejected(fn () => $controller->save(requestFor(1, $payload), 2), 422);
$payload['amendment_reason'] = 'Corrected clinical narrative';
$payload['update_current'] = true;
$amended = $controller->save(requestFor(1, $payload), 2)->getData(true);
check(count($amended['history']) === 3, 'All revisions remain available.');
check($controller->revision(requestFor(1), 2, $signed['history'][0]['id'])->getData(true)['content'] === $signed['dossier']['content'], 'Saving edits to a signed record preserves the signed revision.');
check($controller->revision(requestFor(1), 2, $result['history'][0]['id'])->getData(true)['content']['sections'][2]['request'] === 'Confidential clinical narrative', 'Prior snapshots remain unchanged.');
$patientsController = new App\Http\Controllers\Psychologist\PsychologistPatientController;
function patientsOverview(array $query = []): array {
    global $app, $patientsController;
    $request = requestFor(1, $query);
    $request->headers->set('X-Inertia', 'true');
    $app->instance('request', $request);
    $request->setUserResolver(fn () => App\Models\User::find(1));
    return json_decode($patientsController->index($request)->toResponse($request)->getContent(), true)['props']['patients'];
}
check(patientsOverview()['total'] === 1, 'Patients without a first session remain available.');
$appointmentId = $db->table('appointments')->where('psychologist_id', 1)->value('id');
$db->table('appointment_sessions')->insert([['appointment_id'=>$appointmentId,'started_at'=>'2026-11-01 10:00:00','duration_minutes'=>30],['appointment_id'=>$appointmentId,'started_at'=>'2026-11-10 10:00:00','duration_minutes'=>45]]);
check(patientsOverview(['search_field'=>'date','search_date'=>'2026-11-01'])['total'] === 0, 'Last-session filter excludes earlier sessions.');
check(patientsOverview(['search_field'=>'date','search_date'=>'2026-11-10'])['total'] === 1, 'Last-session filter matches latest session.');
echo "Record ownership, encryption, saves, conflicts, response logic, signing, amendment reasons and immutable snapshots passed.\n";
echo "Patient access before first session and last-session date filters passed.\n";
foreach (['fr','ar'] as $locale) {
    $localizedPayload = ['version'=>3, 'status'=>'signed', 'locale'=>$locale, 'content'=>['sections'=>[1=>['mode'=>'Online']], 'followups'=>[]]];
    try { $controller->save(requestFor(1, $localizedPayload), 2); throw new RuntimeException('Expected a localized validation failure.'); }
    catch (Illuminate\Validation\ValidationException $e) {
        $expected = App\Support\PatientRecordTranslation::message($locale, 'requiredField', ['part'=>1, 'field'=>App\Support\PatientRecordTranslation::term($locale, 'Consent verified against administrative record')]);
        check($e->errors()['content'][0] === $expected, 'Validation messages and clinical field names use the requested locale.');
    }
}
echo "French and Arabic clinical validation messages passed.\n";

// One account can book for several people; records and notes follow the actual recipient.
$beneficiaryAppointments = [];
foreach ([['Sara','Ben Salah','1994-02-01'],['sara','ben salah','1994-02-01'],['Omar','Ben Salah','2000-03-01'],['Sara','Ben Salah','2001-02-01']] as $index => [$first,$last,$dob]) {
    $appointment = $db->table('appointments')->insertGetId(['patient_id'=>2,'psychologist_id'=>1,'booking_for'=>'other']);
    $beneficiaryAppointments[] = $appointment;
    $db->table('appointment_beneficiaries')->insert(['appointment_id'=>$appointment,'first_name'=>$first,'last_name'=>$last,'date_of_birth'=>$dob,'gender'=>'female']);
    $session = $db->table('appointment_sessions')->insertGetId(['appointment_id'=>$appointment,'started_at'=>'2026-11-'.(11+$index).' 12:00:00','duration_minutes'=>40+$index]);
    $db->table('appointment_session_notes')->insert(['appointment_session_id'=>$session,'patient_id'=>2,'psychologist_id'=>1,'session_date'=>'2026-11-'.(11+$index).' 12:00:00','subjective'=>'Recipient note '.$index]);
}
$overview = patientsOverview();
check($overview['total'] === 4, 'Self and three distinct recipients have separate entries; repeat bookings group together.');
$self = collect($overview['data'])->firstWhere('recipient_key', 'self');
check($self['name'] === 'Mounir Ben Ali' && $self['first_name'] === 'Mounir' && $self['last_name'] === 'Ben Ali', 'List uses profile first and last names rather than account nickname.');
check($self['last_session_duration'] === 45, 'Self session details exclude beneficiary consultations.');
$sara = collect($overview['data'])->first(fn ($row) => $row['date_of_birth'] === '1994-02-01');
check($sara['name'] === 'Sara Ben Salah' && $sara['last_session_duration'] === 41, 'Beneficiary full name and most recent own session are displayed.');
check(patientsOverview(['search_field'=>'patient','search_query'=>'Sara Ben Salah'])['total'] === 2, 'Full-name search finds both recipients with different birth dates.');
check(patientsOverview(['search_field'=>'patient','search_query'=>'Mounir Ben Ali'])['total'] === 1, 'Full-name search finds the account holder profile.');
$recipientParams = ['recipient_appointment_id'=>$beneficiaryAppointments[0]];
$beneficiaryRecord = $controller->show(requestFor(1, $recipientParams), 2)->getData(true);
check($beneficiaryRecord['dossier'] === null && $beneficiaryRecord['metadata']['name'] === 'Sara Ben Salah', 'Beneficiary receives a separate record with their own full name.');
check($beneficiaryRecord['metadata']['age'] === \Carbon\Carbon::parse('1994-02-01')->age && count($beneficiaryRecord['metadata']['sessions']) === 2, 'Beneficiary age and session references match the actual person.');
$beneficiaryPayload = $recipientParams + ['version'=>0,'status'=>'saved','content'=>['sections'=>[2=>['request'=>'Sara clinical history']], 'followups'=>[]]];
$finishedSession = $db->table('appointment_sessions')->where('appointment_id', $beneficiaryAppointments[0])->first();
$db->table('appointment_sessions')->where('id', $finishedSession->id)->update(['ended_at' => '2026-11-11 12:40:00']);
$db->table('appointment_sessions')->where('appointment_id', $beneficiaryAppointments[1])
    ->update(['ended_at' => '2026-11-12 12:00:00', 'duration_minutes' => 0]);
$sessionMetadata = $controller->show(requestFor(1, $recipientParams), 2)->getData(true)['metadata'];
$sessionContext = $sessionMetadata['appointment_session'];
check($sessionContext['id'] === $finishedSession->id && $sessionContext['duration_minutes'] === 40, 'Appointment notes receive the completed session context for this recipient.');
check(array_column($sessionMetadata['completed_sessions'], 'id') === [$finishedSession->id], 'Only sessions that took place and ended for this recipient populate follow-ups.');
$followup = ['appointment_session_id' => $finishedSession->id, 'session_date' => '2026-11-11T12:00', 'duration' => '40', 'mode' => 'Online', 'session_notes' => 'Shared follow-up narrative'];
$beneficiaryPayload['content']['followups'][] = $followup;
$duplicateFollowup = $beneficiaryPayload;
$duplicateFollowup['content']['followups'][] = $followup;
rejected(fn () => $controller->save(requestFor(1, $duplicateFollowup), 2), 422);
$wrongRecipient = array_replace($beneficiaryPayload, ['recipient_appointment_id' => $beneficiaryAppointments[2]]);
rejected(fn () => $controller->save(requestFor(1, $wrongRecipient), 2), 422);
$savedBeneficiary = $controller->save(requestFor(1, $beneficiaryPayload), 2)->getData(true);
check($savedBeneficiary['dossier']['status'] === 'saved', 'Saving has no draft state.');
$repeat = $controller->show(requestFor(1, ['recipient_appointment_id'=>$beneficiaryAppointments[1]]), 2)->getData(true);
check($repeat['dossier']['id'] === $savedBeneficiary['dossier']['id'], 'Repeated bookings for the same person open the same record.');
check($repeat['dossier']['content']['followups'] === [$followup], 'Follow-up notes saved for an appointment are available in the same current clinical record.');
check($controller->show(requestFor(1), 2)->getData(true)['dossier']['id'] !== $savedBeneficiary['dossier']['id'], 'Account holder record remains separate.');
check($controller->show(requestFor(1, ['recipient_appointment_id'=>$beneficiaryAppointments[2]]), 2)->getData(true)['dossier'] === null, 'Sibling record does not inherit clinical history.');
rejected(fn () => $controller->show(requestFor(3, $recipientParams), 2), 403);
rejected(fn () => $controller->show(requestFor(1, $recipientParams), 4), 403);
rejected(fn () => $controller->save(requestFor(3, $beneficiaryPayload), 2), 403);
rejected(fn () => $controller->revision(requestFor(1, $recipientParams), 2, $result['history'][0]['id']), 404);
check(count($patientsController->notes(requestFor(1, $recipientParams), 2)->getData(true)) === 2, 'Notes are filtered to the actual recipient.');
check(count($patientsController->notes(requestFor(1), 2)->getData(true)) === 0, 'Account holder does not inherit beneficiary notes.');
echo "Full names, beneficiary ages, repeated bookings, person-specific records, history, notes, search and authorization passed.\n";

$oldRevision = $result['history'][0]['id'];
$currentRevision = $amended['history'][0]['id'];
rejected(fn () => $controller->deleteRevision(requestFor(2), 2, $oldRevision), 403);
rejected(fn () => $controller->deleteRevision(requestFor(3), 2, $oldRevision), 404);
rejected(fn () => $controller->deleteRevision(requestFor(1, $recipientParams), 2, $oldRevision), 404);
rejected(fn () => $controller->deleteRevision(requestFor(1), 2, $savedBeneficiary['history'][0]['id']), 404);
rejected(fn () => $controller->deleteRevision(requestFor(1), 2, $currentRevision), 422);
$beforeDelete = $controller->show(requestFor(1), 2)->getData(true)['dossier'];
$deleted = $controller->deleteRevision(requestFor(1), 2, $oldRevision)->getData(true);
check(count($deleted['history']) === 2, 'Deleting removes only the selected historical version.');
rejected(fn () => $controller->revision(requestFor(1), 2, $oldRevision), 404);
rejected(fn () => $controller->deleteRevision(requestFor(1), 2, $oldRevision), 404);
$afterDelete = $controller->show(requestFor(1), 2)->getData(true)['dossier'];
check($beforeDelete === $afterDelete, 'Deleting an older version never changes the current clinical record.');
check($controller->show(requestFor(1, $recipientParams), 2)->getData(true)['dossier']['id'] === $savedBeneficiary['dossier']['id'], 'Deleting a historical version leaves other recipients unchanged.');
$next = $payload; $next['version'] = 3;
$next['update_current'] = false;
$next['content'] = $controller->revision(requestFor(1), 2, $signed['history'][0]['id'])->getData(true)['content'];
$newSave = $controller->save(requestFor(1, $next), 2)->getData(true);
check($newSave['dossier']['version'] === 4, 'Version numbering remains monotonic after deleting history.');
check(count($newSave['history']) === 3, 'Saving after deletion preserves remaining versions.');
check($newSave['dossier']['content'] === $next['content'], 'Saving a historical snapshot makes its content current.');
$next['version'] = 4;
$same = $controller->save(requestFor(1, $next), 2)->getData(true);
check($same['dossier'] === $newSave['dossier'] && count($same['history']) === 3, 'Saving restored content again creates no revision.');
$target = $amended['history'][0]['id'];
$activate = ['version' => 4, 'amendment_reason' => 'Select the amended record'];
rejected(fn () => $controller->activateRevision(requestFor(1, $recipientParams + $activate), 2, $target), 404);
rejected(fn () => $controller->activateRevision(requestFor(1, ['version' => 4]), 2, $target), 422);
$activated = $controller->activateRevision(requestFor(1, $activate), 2, $target)->getData(true);
check($activated['history'] === $newSave['history'], 'Activation reuses an existing revision without rewriting the revision history.');
check($activated['dossier']['current_revision_id'] === $target && $activated['dossier']['content'] === $amended['dossier']['content'], 'The selected revision is persisted as current.');
check($db->table('patient_dossier_revision_activations')->value('amendment_reason') === $activate['amendment_reason'], 'Activation retains the amendment reason.');
rejected(fn () => $controller->save(requestFor(1, $next), 2), 409);
rejected(fn () => $controller->deleteRevision(requestFor(1), 2, $target), 422);
$unchangedActive = ['version' => $activated['dossier']['version'], 'status' => 'saved', 'content' => $activated['dossier']['content']];
$same = $controller->save(requestFor(1, $unchangedActive), 2)->getData(true);
check($same['dossier'] === $activated['dossier'] && $same['history'] === $activated['history'], 'Saving the active snapshot unchanged preserves the selection.');
$deleted = $controller->deleteRevision(requestFor(1), 2, $newSave['history'][0]['id'])->getData(true);
check(count($deleted['history']) === 2, 'A newer snapshot can be deleted when an older one is current.');
$unchangedActive['content']['sections'][2]['request'] = 'New clinical edit';
$edited = $controller->save(requestFor(1, $unchangedActive + $activate), 2)->getData(true);
check($edited['dossier']['current_revision_id'] === null && $edited['history'][0]['version'] === $edited['dossier']['version'], 'A substantive edit makes its new snapshot current.');
$activate['version'] = $edited['dossier']['version'];
$older = $controller->activateRevision(requestFor(1, $activate), 2, $target)->getData(true);
$inPlace = [
    'version' => $older['dossier']['version'], 'status' => 'saved', 'update_current' => true,
    'amendment_reason' => 'Updated multiple sections in the current revision',
    'content' => $older['dossier']['content'],
];
$inPlace['content']['sections'][2]['request'] = 'Updated consultation request';
$inPlace['content']['sections'][8]['risk_notes'] = 'Updated assessment';
$inPlace['content']['followups'][] = ['session_notes' => 'Updated follow-up'];
$updated = $controller->save(requestFor(1, $inPlace), 2)->getData(true);
check($updated['dossier']['current_revision_id'] === $target && count($updated['history']) === count($older['history']), 'Saving edits keeps the selected revision and history length.');
check($controller->revision(requestFor(1), 2, $target)->getData(true)['content'] === $inPlace['content'], 'The selected history entry contains all edits.');
check($controller->revision(requestFor(1), 2, $edited['history'][0]['id'])->getData(true)['content'] === $edited['dossier']['content'], 'Editing the selected revision preserves other snapshots.');
rejected(fn () => $controller->save(requestFor(1, $inPlace), 2), 409);
$inPlace['version'] = $updated['dossier']['version'];
$inPlace['content']['sections'][2]['reasons'] = ['Anxiety / Stress', 'Family difficulties'];
$inPlace['content']['sections'][2]['reasons_other'] = '';
$inPlace['content']['sections'][2]['request'] = '  Updated consultation request  ';
$jsonRequest = Illuminate\Http\Request::create('/dossier', 'PUT', [], [], [],
    ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
    json_encode($inPlace, JSON_THROW_ON_ERROR));
$jsonRequest->setUserResolver(fn () => App\Models\User::find(1));
$receipt = (new App\Http\Middleware\TrimStrings)->handle($jsonRequest,
    fn ($request) => (new Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull)->handle($request,
        fn ($request) => $controller->save($request, 2)))->getData(true);
$expectedReasons = ['Anxiety / Stress', 'Family difficulties'];
check($receipt['dossier']['content']['sections'][2]['reasons'] === $expectedReasons, 'The JSON save response confirms the selected reasons.');
$opened = $controller->show(requestFor(1), 2)->getData(true);
check($opened['dossier']['content']['sections'][2]['reasons'] === $expectedReasons, 'Reopening the current record loads the selected reasons.');
check($controller->revision(requestFor(1), 2, $target)->getData(true)['content']['sections'][2]['reasons'] === $expectedReasons, 'Reopening the saved history entry loads the selected reasons.');
echo "Historical version deletion, current-version protection, ownership, recipient isolation and subsequent saves passed.\n";
