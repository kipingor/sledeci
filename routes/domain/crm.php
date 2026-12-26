<?php

use App\Http\Controllers\Web\ActivityController;
use App\Http\Controllers\Web\ContactController;
use App\Http\Controllers\Web\EmailLeadController;
use App\Http\Controllers\Web\OpportunityController;
use App\Http\Controllers\Web\PipelineController;
use App\Http\Controllers\Web\ProposalController;
use App\Http\Controllers\Web\ProspectController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| CRM: pipelines, opportunities, contacts, activities
|--------------------------------------------------------------------------
*/

Route::resource('pipelines', PipelineController::class);
Route::resource('opportunities', OpportunityController::class);

Route::resource('contacts', ContactController::class)->only(['index', 'create', 'store', 'show', 'edit', 'update', 'destroy']);
Route::post('contacts/{contact}/regenerate-email', [ContactController::class, 'regenerateEmail'])->name('contacts.regenerate-email');
Route::post('contacts/{contact}/mark-initial-sent', [ContactController::class, 'markInitialSent'])->name('contacts.mark-initial-sent');
Route::post('contacts/{contact}/convert-to-lead', [ContactController::class, 'convertToLead'])->name('contacts.convert-to-lead');
Route::post('contacts/{contact}/send-email/{followUp?}', [ContactController::class, 'sendEmail'])->scopeBindings()->name('contacts.send-email');
Route::post('contacts/{contact}/follow-ups/{followUp}/send', [ContactController::class, 'sendFollowUp'])->scopeBindings()->name('contacts.follow-ups.send');
Route::patch('contacts/{contact}/follow-ups/{followUp}', [ContactController::class, 'updateFollowUp'])->scopeBindings()->name('contacts.follow-ups.update');

Route::resource('proposals', ProposalController::class)->only(['index', 'store', 'update', 'destroy']);
Route::get('proposals/{proposal}/pdf', [ProposalController::class, 'pdf'])->name('proposals.pdf');
Route::post('proposals/{proposal}/send', [ProposalController::class, 'send'])->name('proposals.send');

Route::get('prospects', [ProspectController::class, 'index'])->name('prospects.index');
Route::post('prospects', [ProspectController::class, 'store'])->name('prospects.store');
Route::patch('prospects/{prospect}', [ProspectController::class, 'update'])->name('prospects.update');
Route::post('prospects/{prospect}/convert', [ProspectController::class, 'convert'])->name('prospects.convert');
Route::patch('prospect-emails/{email}', [ProspectController::class, 'updateEmail'])->name('prospects.emails.update');
Route::post('prospect-emails/{email}/send', [ProspectController::class, 'send'])->name('prospects.emails.send');
Route::post('prospect-emails/{email}/confirm', [ProspectController::class, 'confirm'])->name('prospects.emails.confirm');

Route::get('email-leads', [EmailLeadController::class, 'index'])->name('email-leads.index');
Route::patch('email-leads/settings', [EmailLeadController::class, 'settings'])->name('email-leads.settings');
Route::post('email-leads/{suggestion}/convert', [EmailLeadController::class, 'convert'])->name('email-leads.convert');
Route::post('email-leads/{suggestion}/dismiss', [EmailLeadController::class, 'dismiss'])->name('email-leads.dismiss');

Route::resource('activities', ActivityController::class);
