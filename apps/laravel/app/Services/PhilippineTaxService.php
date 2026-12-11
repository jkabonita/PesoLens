<?php

namespace App\Services;

class PhilippineTaxService
{
    public const SOURCES = [
        ['name' => 'BIR · TRAIN withholding and annual tables', 'url' => 'https://www.bir.gov.ph/WithHoldingTax', 'effective' => '2023-01-01', 'note' => 'Tables retrieved from BIR public dataset 192. Monthly withholding differs slightly from annualized tax because of table rounding.'],
        ['name' => 'SSS · Circular 2024-006', 'url' => 'https://www.sss.gov.ph/wp-content/uploads/2024/12/Cir-2024-006-Employers-scaled.jpg', 'effective' => '2025-01-01', 'note' => 'Business employers and employees. Employee share 5% of bracketed MSC; employer share 10% plus employer-only EC.'],
        ['name' => 'PhilHealth · Advisory 2025-0002', 'url' => 'https://www.philhealth.gov.ph/advisories/2025/PA2025-0002.pdf', 'effective' => '2025-01-01', 'note' => 'Last retrieved premium advisory: 5% of monthly basic salary, floor ₱10,000 and ceiling ₱100,000. Employee/employer shares split equally. No claim that a new 2026 advisory was found.'],
        ['name' => 'Pag-IBIG · Circular 460', 'url' => 'https://www.pagibigfund.gov.ph/document/pdf/circulars/provident/HDMF%20Circular%20No.%20460%20-%20Increase%20in%20the%20Maximum%20Fund%20Salary.pdf', 'effective' => '2024-02-01', 'note' => 'Reviewed policy assumption: maximum fund salary ₱10,000; employee 1% up to ₱1,500, otherwise 2%; employer 2%. Direct source currently presents a browser challenge. Confirm against your payslip.'],
    ];

    private function cents(float $value): int
    {
        return (int) round($value * 100, 0, PHP_ROUND_HALF_UP);
    }

    private function percent(int $cents, int $numerator, int $denominator = 100): int
    {
        return intdiv($cents * $numerator + intdiv($denominator, 2), $denominator);
    }

    public function monthlyTaxCents(int $taxable): int
    {
        foreach ([[66666700, 18354180, 35], [16666700, 3354180, 30], [6666700, 854180, 25], [3333300, 187500, 20], [2083300, 0, 15]] as [$floor, $fixed, $rate]) {
            if ($taxable > $floor) {
                return $fixed + $this->percent($taxable - $floor, $rate);
            }
        }

        return 0;
    }

    public function annualTaxCents(int $taxable): int
    {
        foreach ([[800000000, 220250000, 35], [200000000, 40250000, 30], [80000000, 10250000, 25], [40000000, 2250000, 20], [25000000, 0, 15]] as [$floor, $fixed, $rate]) {
            if ($taxable > $floor) {
                return $fixed + $this->percent($taxable - $floor, $rate);
            }
        }

        return 0;
    }

    public function calculate(array $input): array
    {
        $gross = $this->cents((float) $input['gross']);
        $basic = $this->cents((float) $input['basic']);
        $exempt = $this->cents((float) ($input['exempt'] ?? 0));
        $other = $this->cents((float) ($input['other_deductions'] ?? 0));
        $union = $this->cents((float) ($input['union_dues'] ?? 0));
        $sssBase = $this->cents((float) ($input['sss_basis'] ?? $input['gross']));
        $fundBase = $this->cents((float) ($input['pagibig_basis'] ?? $input['gross']));
        $msc = min(3500000, max(500000, intdiv($sssBase + 25000, 50000) * 50000));
        $sss = $this->percent($msc, 5);
        $sssEmployer = $this->percent($msc, 10);
        $ec = $msc >= 1500000 ? 3000 : 1000;
        $phTotal = $this->percent(min(10000000, max(1000000, $basic)), 5);
        $ph = $this->percent($phTotal, 1, 2);
        $pagibig = $this->percent(min(1000000, $fundBase), $fundBase <= 150000 ? 1 : 2);
        $pagibigEmployer = $this->percent(min(1000000, $fundBase), 2);
        $statutory = $sss + $ph + $pagibig;
        $taxable = max(0, $gross - $exempt - $statutory - $union);
        $tax = $this->monthlyTaxCents($taxable);
        $annualBonus = $this->cents((float) ($input['annual_benefits'] ?? 0));
        $annualTaxable = $taxable * 12 + max(0, $annualBonus - 9000000);
        $amounts = ['gross' => $gross, 'basic' => $basic, 'exempt' => $exempt, 'sss' => $sss, 'sss_msc' => $msc,
            'philhealth' => $ph, 'pagibig' => $pagibig, 'statutory' => $statutory, 'union_dues' => $union,
            'taxable' => $taxable, 'withholding' => $tax, 'other_deductions' => $other,
            'take_home' => $gross - $statutory - $union - $tax - $other,
            'employer_sss' => $sssEmployer, 'employer_ec' => $ec, 'employer_philhealth' => $phTotal - $ph,
            'employer_pagibig' => $pagibigEmployer, 'annual_taxable_projection' => $annualTaxable,
            'annual_tax_projection' => $this->annualTaxCents($annualTaxable)];

        return ['amounts' => array_map(fn ($cents) => $cents / 100, $amounts), 'sources' => self::SOURCES,
            'method' => 'Private-sector employee monthly estimate using integer centavos. Annual projection assumes 12 identical months. Employer contributions are not deducted from employee pay.',
            'limitations' => ['Not an annual tax return, mixed-income, self-employed, OFW, government/GSIS or kasambahay calculation.', 'Minimum-wage-earner exemptions and de minimis benefits require eligibility; enter only verified exempt compensation.', 'Loan/voluntary deductions reduce take-home pay without automatically reducing taxable compensation.', 'Policy sources are versioned; changed source text requires review before tax rules change. Pag-IBIG source currently blocked.']];
    }
}
