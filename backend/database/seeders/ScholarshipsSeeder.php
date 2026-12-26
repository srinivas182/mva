<?php

namespace Database\Seeders;

use App\Models\Scholarship;
use Illuminate\Database\Seeder;

/**
 * Sprint 22D: a starting list of government scholarships for Karnataka NEET and JEE students,
 * worded carefully and not marked verified: HQ checks each on the portal, sets this year's
 * deadline and can add more. Amounts and limits change, so the "check" line says what to confirm.
 */
class ScholarshipsSeeder extends Seeder
{
    public function run(): void
    {
        $obc = ['cat1', '2a', '2b', '3a', '3b'];
        $rows = [
            ['name' => 'Post-matric scholarship and fee concession (Backward Classes)', 'provider' => 'Backward Classes Welfare Department, Karnataka (SSP)', 'link' => 'https://ssp.postmatric.karnataka.gov.in',
                'who' => 'Karnataka students in Category 1, 2A, 2B, 3A and 3B studying after Class 10, including medical and engineering courses.',
                'amount' => 'Fee concession and a yearly scholarship; amounts depend on the course and family income.',
                'documents' => 'Caste and income certificate (with RD number), Aadhaar, bank account in the student’s name, college admission details.',
                'rules' => ['states' => ['karnataka'], 'categories' => $obc, 'check' => 'Income limits differ by category and course; see the portal for this year.']],
            ['name' => 'Vidyasiri food and accommodation help', 'provider' => 'Backward Classes Welfare Department, Karnataka (SSP)', 'link' => 'https://ssp.postmatric.karnataka.gov.in',
                'who' => 'Karnataka backward-class students after Class 10 who did not get a government hostel seat and stay away from home to study.',
                'amount' => 'A monthly amount for food and stay during the academic year (₹1,500 a month for 10 months in recent years).',
                'documents' => 'Caste and income certificate, Aadhaar, bank account, proof of where you stay.',
                'rules' => ['states' => ['karnataka'], 'categories' => $obc, 'check' => 'Distance from home, hostel and income rules apply.']],
            ['name' => 'Post-matric scholarship and fee reimbursement (SC)', 'provider' => 'Social Welfare Department, Karnataka (SSP)', 'link' => 'https://ssp.postmatric.karnataka.gov.in',
                'who' => 'Karnataka SC students after Class 10. Professional courses such as MBBS and engineering get fee reimbursement within the income limits.',
                'amount' => 'Full or part fee reimbursement and a maintenance allowance, depending on family income.',
                'documents' => 'Caste certificate (Form D, with RD number), income certificate, Aadhaar, bank account, admission details.',
                'rules' => ['states' => ['karnataka'], 'categories' => ['sc'], 'check' => 'This year’s income limits for full and part reimbursement.']],
            ['name' => 'Post-matric scholarship and fee reimbursement (ST)', 'provider' => 'Tribal Welfare Department, Karnataka (SSP)', 'link' => 'https://ssp.postmatric.karnataka.gov.in',
                'who' => 'Karnataka ST students after Class 10. Professional courses such as MBBS and engineering get fee reimbursement within the income limits.',
                'amount' => 'Full or part fee reimbursement and a maintenance allowance, depending on family income.',
                'documents' => 'Caste certificate (Form D, with RD number), income certificate, Aadhaar, bank account, admission details.',
                'rules' => ['states' => ['karnataka'], 'categories' => ['st'], 'check' => 'This year’s income limits for full and part reimbursement.']],
            ['name' => 'Central Sector Scheme of Scholarships for College and University Students', 'provider' => 'Ministry of Education, Government of India (NSP)', 'link' => 'https://scholarships.gov.in',
                'who' => 'Students in the top 20 percentile of their Class 12 board who join a regular degree course and whose family income is within the limit.',
                'amount' => 'A yearly scholarship through the degree (about ₹12,000 a year in the first years in recent years).',
                'documents' => 'Class 12 marks card, income certificate, Aadhaar, bank account, admission details.',
                'rules' => ['income' => ['below_2_5', '2_5_to_8'], 'check' => 'Your Class 12 percentile and this year’s income limit (₹4.5 lakh in recent years).']],
            ['name' => 'AICTE Pragati scholarship for girls (technical degrees)', 'provider' => 'AICTE, Government of India (NSP)', 'link' => 'https://scholarships.gov.in',
                'who' => 'Girls admitted to the first year of an AICTE-approved degree course (such as engineering) whose family income is within the limit.',
                'amount' => 'A yearly amount for fees and study needs (₹50,000 a year in recent years).',
                'documents' => 'Class 12 marks card, admission letter, income certificate, Aadhaar, bank account.',
                'rules' => ['tracks' => ['jee'], 'income' => ['below_2_5', '2_5_to_8'], 'check' => 'For girls only; this year’s income limit (₹8 lakh in recent years).']],
            ['name' => 'Post-matric scholarship for minority communities', 'provider' => 'Minority Welfare Department, Karnataka (SSP)', 'link' => 'https://ssp.postmatric.karnataka.gov.in',
                'who' => 'Karnataka students from notified minority communities studying after Class 10.',
                'amount' => 'Fee help and a yearly scholarship, depending on the course and income.',
                'documents' => 'Income certificate, Aadhaar, bank account, admission details.',
                'rules' => ['states' => ['karnataka'], 'check' => 'For minority communities only. Mayura does not ask about religion, so check the portal.']],
        ];
        foreach ($rows as $r) {
            Scholarship::query()->firstOrCreate(['name' => $r['name']], $r + ['verified' => false, 'active' => true]);
        }
    }
}
