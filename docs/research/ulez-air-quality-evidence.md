# ULEZ and air quality: sources for answering skeptics

Researched 20 December 2026 to answer common questions about whether ULEZ
works and who controls the air quality data. Pages marked
**checked** were opened and read; the others are known only from search results
or abstracts.

## Who runs the London air data

London Air Quality Network (LAQN), https://londonair.org.uk — **checked**
- Provided by the Environmental Research Group (ERG) of Imperial College London.
  It was run from King's College London until the group moved to Imperial.
- The network was formed in 1993, long before ULEZ (2019).
- The monitoring sites are owned and funded by local authorities, Business
  Improvement Districts, TfL and Defra. The site owner decides where a monitor
  goes; Imperial only advises.
- About page: https://londonair.org.uk/LondonAir/General/about.aspx
- Copyright and disclaimer page:
  https://www.londonair.org.uk/london/asp/copyright.asp
  - Data under 12 months old is provisional, may change after "further
    ratification" (standard QA/QC), and its accuracy isn't guaranteed.
  - The data itself belongs to the funding local authority, not TfL or the Mayor.
  - The old `/LondonAir/General/disclaimer.aspx` URL returns 404.
- Contact: erg-enquiries@imperial.ac.uk

Defra's AURN (national network), https://uk-air.defra.gov.uk/networks/network-info?view=aurn — **checked**
- Published by Defra. It is the UK's largest automatic monitoring network.
- Bureau Veritas is contracted to manage and co-ordinate it.
- The National Physical Laboratory checks the London sites' data, and Ricardo
  checks the rest.
- Imperial manages 15 London council sites that are part of the AURN.

## Independent studies

**Ma, Graham & Stettler (2021)**, "Has the Ultra Low Emission Zone in London
improved air quality?", *Environmental Research Letters* 16(12) — **checked**
(Imperial news page)
- DOI: https://doi.org/10.1088/1748-9326/ac30c1
- Press release: https://www.imperial.ac.uk/news/231894/london-pollution-improved-with-evidence-small/ (16 November 2021)
- Imperial College, Civil and Environmental Engineering. Used publicly available
  monitoring data for the 12 weeks from 25 February to 20 May 2019.
- 2019 central ULEZ: NO2 fell by **less than 3% on average**, up to 9% at some
  sites. The effects on ozone and PM2.5 were not significant.
- Most of London's improvement was a longer-term trend that started before ULEZ.

**Tong, Dai, Cole, Elliott, Bartington, Liu & Shi (2025)**, "Further improvement
in London's air quality demands more than the Ultra Low Emission Zone policy",
*npj Clean Air* 1, 29 (published 22 October 2025, CC BY) — full text **checked**
at https://www.nature.com/articles/s44407-025-00030-9 (also PMC12545172)
- DOI: https://doi.org/10.1038/s44407-025-00030-9
- All authors are at the University of Birmingham.
- Funded by the Wellcome Trust, Research England and the Natural Environment
  Research Council.
- 2019 central ULEZ: NO2 fell **19.6% at traffic sites** (about 13.3 µg/m³) and
  **8.2% at urban background sites** (about 2.7 µg/m³) in the first three months,
  with some benefit spilling into inner and outer London.
- 2023 London-wide expansion: **"no detectable impact on NO2"**.
- PM2.5: no significant benefit.
- The authors conclude ULEZ alone is not enough, and NO2 stays well above the
  WHO guideline.
- Method: machine-learning "deweathering" plus an augmented synthetic control,
  using 124 London sites (AURN and LAQN) with 60 sites in other UK cities as the
  control. Covers 2019 (ULEZ1) and 2023 (ULEZ3). The 2021 inner expansion was
  left out because it overlapped COVID.
- 2019 traffic sites in central London were still 17.8% lower after 11 months.
- For 2023, NO2, NOx and PM2.5 showed no significant change against the
  counterfactual in the three months after it started.
- The authors' explanation: the scrappage scheme and the early announcement may
  have led people to replace cars before August 2023, and commuting had already
  changed after the pandemic. So the effect may have come before the start date,
  which this method can't see.
- The authors declare no competing interests.

## City Hall and TfL's own reports (not independent)

- London-wide ULEZ one-year report, published by the GLA in **March 2025** —
  **checked** (full PDF read)
  - Page: https://www.london.gov.uk/programmes-strategies/environment-and-climate-change/environment-and-climate-change-publications/london-wide-ultra-low-emission-zone-one-year-report
  - PDF: https://content.tfl.gov.uk/london-wide-ulez-one-year-report.pdf (15 MB)
  - Written by the GLA and TfL. A six-member international advisory group of
    independent experts reviewed the methods and results.
  - Outer London roadside NO2 was 4.8% lower (1.1 µg/m³) by September 2024 than
    the modelled "No London-wide ULEZ" scenario, up from 2.3% (0.6 µg/m³) in
    September 2023.
  - The impact is measured from December 2022, when the expansion was announced,
    not from the August 2023 start. That partly explains the difference from the
    Birmingham study.
  - It used 92 roadside and urban background NO2 sites.
  - Overall trend: roadside NO2 fell 63% in central, 54% in inner and 49% in
    outer London from 2017 to 2024, against 33% in the rest of England. Sites
    over the NO2 annual legal limit fell from 46 in 2017 to 3 in 2024.
  - By September 2024, 96.7% of vehicles met the standard.
- Earlier reports claim NO2 was 46% lower in central London and 21% lower in
  inner London than it would otherwise have been. These are modelled estimates
  that Dr Gary Fuller (Imperial) peer reviewed.

## Charges and penalties

TfL, https://tfl.gov.uk/modes/driving/ultra-low-emission-zone/penalty-charges-for-ulez — **checked**
- The daily charge is £12.50 and must be paid by midnight on the third day after
  driving in the zone.
- An unpaid charge becomes a £180 penalty charge notice (PCN), reduced to £90 if
  paid within 14 days. This applies to cars, vans and motorcycles up to
  3.5 tonnes.
- What Car? reported 1,683,552 ULEZ PCNs issued between 1 April 2025 and
  31 March 2026, citing TfL data (not checked against TfL):
  https://whatcar.com/news/drivers-hit-with-ulez-fines-every-19-seconds-as-millions-issued-in-past-year

## Summary

- **Who controls the data:** councils, TfL, Defra and business districts own the
  monitors, Imperial runs the network, and Defra has its own national network.
  Data changing in its first 12 months is routine checking, not tampering.
- **Has the air got cleaner:** yes, London's air has improved since the 2010s.
- **The original 2019 zone:** it helped, by between under 3% and about 20% NO2
  depending on the study and method.
- **The 2023 London-wide expansion:** the Birmingham study finds no measurable
  NO2 effect after the start date. City Hall's own modelling, measured from the
  December 2022 announcement, finds a small one (4.8%). The two can both be true
  if people replaced their cars before the zone started.
- **What to avoid saying:** "most monitors show improvement because of ULEZ" goes
  further than the independent evidence.

## On the site

- 20 December 2026: a short version (charges, the three studies, who runs the
  monitors) was added to the About page under "What it costs" and "Does the
  ULEZ cut pollution?".
