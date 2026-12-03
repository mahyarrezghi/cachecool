<div class="rounded-lg border border-gray-200 bg-white shadow-xs">
    <div class="border-b border-gray-100 px-5 py-4">
        <h3 class="font-semibold text-gray-900">Legal and terms</h3>
        <p class="mt-1 text-sm text-gray-500">
            Edit the public legal pages here. Set a terms version to require every signed-in user to accept the current terms.
        </p>
    </div>

    <form method="POST" action="{{ route('admin.settings.legal.update') }}" class="space-y-5 px-5 py-5">
        @csrf
        @method('PATCH')

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <x-input-label for="legal_company_name" value="Legal company name" />
                <x-text-input id="legal_company_name" name="legal_company_name" type="text" class="mt-1 block w-full"
                              :value="old('legal_company_name', $legalCompanyName)" placeholder="Falls back to billing company or app name" />
                <x-input-error :messages="$errors->get('legal_company_name')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="legal_contact_email" value="Legal contact email" />
                <x-text-input id="legal_contact_email" name="legal_contact_email" type="email" class="mt-1 block w-full"
                              :value="old('legal_contact_email', $legalContactEmail)" placeholder="Falls back to the mail from address" />
                <x-input-error :messages="$errors->get('legal_contact_email')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="legal_jurisdiction" value="Governing jurisdiction" />
                <x-text-input id="legal_jurisdiction" name="legal_jurisdiction" type="text" class="mt-1 block w-full"
                              :value="old('legal_jurisdiction', $legalJurisdiction)" placeholder="Example: England and Wales" />
                <x-input-error :messages="$errors->get('legal_jurisdiction')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="legal_effective_date" value="Effective date" />
                <x-text-input id="legal_effective_date" name="legal_effective_date" type="text" class="mt-1 block w-full"
                              :value="old('legal_effective_date', $legalEffectiveDate)" placeholder="Example: 1 January 2027" />
                <x-input-error :messages="$errors->get('legal_effective_date')" class="mt-2" />
            </div>
        </div>

        <div class="max-w-md">
            <x-input-label for="legal_terms_version" value="Terms version" />
            <x-text-input id="legal_terms_version" name="legal_terms_version" type="text" class="mt-1 block w-full"
                          :value="old('legal_terms_version', $legalTermsVersion)" placeholder="Example: 2027-01-01" />
            <p class="mt-1 text-xs text-gray-500">
                Leave blank to disable acceptance prompts. Changing this value prompts every user to accept again.
            </p>
            <x-input-error :messages="$errors->get('legal_terms_version')" class="mt-2" />
        </div>

        <div class="space-y-4 border-t border-gray-100 pt-5">
            <div>
                <h4 class="text-sm font-semibold text-gray-900">Legal page content</h4>
                <p class="mt-1 text-xs text-gray-500">
                    Markdown is supported. Raw HTML is stripped. Available placeholders:
                    <code class="rounded bg-gray-100 px-1">:app_name</code>,
                    <code class="rounded bg-gray-100 px-1">:company</code>,
                    <code class="rounded bg-gray-100 px-1">:contact_email</code>,
                    <code class="rounded bg-gray-100 px-1">:jurisdiction</code>,
                    <code class="rounded bg-gray-100 px-1">:effective_date</code>.
                    Leave a field empty to restore its built-in default.
                </p>
            </div>

            <div>
                <x-input-label for="legal_terms_content" value="Terms of Service" />
                <textarea id="legal_terms_content" name="legal_terms_content" rows="14"
                          class="mt-1 block w-full rounded-md border-gray-300 font-mono text-xs shadow-xs focus:border-brand-500 focus:ring-brand-500">{{ old('legal_terms_content', $legalTermsContent) }}</textarea>
                <x-input-error :messages="$errors->get('legal_terms_content')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="legal_privacy_content" value="Privacy Policy" />
                <textarea id="legal_privacy_content" name="legal_privacy_content" rows="14"
                          class="mt-1 block w-full rounded-md border-gray-300 font-mono text-xs shadow-xs focus:border-brand-500 focus:ring-brand-500">{{ old('legal_privacy_content', $legalPrivacyContent) }}</textarea>
                <x-input-error :messages="$errors->get('legal_privacy_content')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="legal_cookies_content" value="Cookie Policy" />
                <textarea id="legal_cookies_content" name="legal_cookies_content" rows="14"
                          class="mt-1 block w-full rounded-md border-gray-300 font-mono text-xs shadow-xs focus:border-brand-500 focus:ring-brand-500">{{ old('legal_cookies_content', $legalCookiesContent) }}</textarea>
                <x-input-error :messages="$errors->get('legal_cookies_content')" class="mt-2" />
            </div>
        </div>

        <div class="border-t border-gray-100 pt-5">
            <h4 class="text-sm font-semibold text-gray-900">Data retention</h4>
            <p class="mt-1 text-xs text-gray-500">
                The daily “Prune retention data” task applies these periods. Use 0 to keep that data indefinitely.
                Invoices are never deleted automatically.
            </p>

            <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <div>
                    <x-input-label for="retention_form_submissions_days" value="Form submissions (days)" />
                    <x-text-input id="retention_form_submissions_days" name="retention_form_submissions_days" type="number" min="0" max="3650"
                                  class="mt-1 block w-full" :value="old('retention_form_submissions_days', $retentionFormSubmissionsDays)" required />
                    <x-input-error :messages="$errors->get('retention_form_submissions_days')" class="mt-2" />
                </div>

                <div>
                    <x-input-label for="retention_closed_tickets_days" value="Closed tickets (days)" />
                    <x-text-input id="retention_closed_tickets_days" name="retention_closed_tickets_days" type="number" min="0" max="3650"
                                  class="mt-1 block w-full" :value="old('retention_closed_tickets_days', $retentionClosedTicketsDays)" required />
                    <x-input-error :messages="$errors->get('retention_closed_tickets_days')" class="mt-2" />
                </div>

                <div>
                    <x-input-label for="retention_activity_logs_days" value="Activity logs (days)" />
                    <x-text-input id="retention_activity_logs_days" name="retention_activity_logs_days" type="number" min="0" max="3650"
                                  class="mt-1 block w-full" :value="old('retention_activity_logs_days', $retentionActivityLogsDays)" required />
                    <x-input-error :messages="$errors->get('retention_activity_logs_days')" class="mt-2" />
                </div>

                <div>
                    <x-input-label for="retention_cron_runs_days" value="Cron runs (days)" />
                    <x-text-input id="retention_cron_runs_days" name="retention_cron_runs_days" type="number" min="0" max="3650"
                                  class="mt-1 block w-full" :value="old('retention_cron_runs_days', $retentionCronRunsDays)" required />
                    <x-input-error :messages="$errors->get('retention_cron_runs_days')" class="mt-2" />
                </div>

                <div>
                    <x-input-label for="retention_failed_jobs_days" value="Failed jobs (days)" />
                    <x-text-input id="retention_failed_jobs_days" name="retention_failed_jobs_days" type="number" min="0" max="3650"
                                  class="mt-1 block w-full" :value="old('retention_failed_jobs_days', $retentionFailedJobsDays)" required />
                    <x-input-error :messages="$errors->get('retention_failed_jobs_days')" class="mt-2" />
                </div>
            </div>
        </div>

        <div class="flex flex-wrap gap-4 text-sm">
            <a href="{{ route('legal.terms') }}" target="_blank" rel="noopener" class="rounded font-medium text-brand-600 underline underline-offset-2 hover:text-brand-700 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500">Preview Terms</a>
            <a href="{{ route('legal.privacy') }}" target="_blank" rel="noopener" class="rounded font-medium text-brand-600 underline underline-offset-2 hover:text-brand-700 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500">Preview Privacy</a>
            <a href="{{ route('legal.cookies') }}" target="_blank" rel="noopener" class="rounded font-medium text-brand-600 underline underline-offset-2 hover:text-brand-700 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500">Preview Cookies</a>
        </div>

        <div class="pt-1">
            <x-primary-button>Save legal settings</x-primary-button>
        </div>
    </form>
</div>
