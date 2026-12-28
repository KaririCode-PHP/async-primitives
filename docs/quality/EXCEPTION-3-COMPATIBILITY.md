# Exception 3 compatibility candidate

This dependency-compatibility increment starts from PR #14 revision
`4a619e2dec5f4c285165ba39f9334503e1ebf276`. No runtime source, DevKit lock,
benchmarks, thresholds or previously declared Specification/ARFA/ASVS
levels changed. The runtime lock retains its original versions; Composer
2.11.4 refreshed its content hash and plugin API metadata.

## Dependency matrix

Measured using admitted DevKit 1.14.2 (PHAR SHA-256
`e327eee05cedd853e5a043468ea4ba194b322067cb03e8df3648e28e92eba637`)
on PHP 8.4.29:

| Composer resolution | Tests | PHPStan max | Psalm level 1 |
| --- | ---: | --- | --- |
| Contract 2.16.0 / Exception 2.1.10 (committed lock) | 752 | PASS | PASS |
| Contract 2.17.3 / Exception 3.0.0 (isolated Composer update) | 752 | PASS | PASS |

The alternate installation resolved the actual published packages at
Contract commit `164b0efea7bbc49ad2a3996403176c5dca50af55` and Exception
commit `23537b11467fea7427a03f821bc7e99fbe394862`, matching their signed
release tag targets. Composer reported no security advisories for either
resolution. The original lock was restored and its packages reinstalled.

## Performance diagnostic on PHP 8.4.29

Using DevKit's unchanged four lanes on PHP 8.4.29 and Valgrind 3.24.0,
both dependency resolutions produced the same counts:

| Lane | Original dependency lock | Alternate dependencies |
| --- | ---: | ---: |
| async-pool / OPcache | 10,452,083 | 10,452,083 |
| async-pool / JIT | 7,984,397 | 7,984,397 |
| async-retry / OPcache | 4,185,090 | 4,185,090 |
| async-retry / JIT | 3,533,415 | 3,533,415 |

This is an exact same-runtime comparison, not formal admission.
The committed baseline requires PHP 8.4.28; DevKit correctly reports
the 8.4.29 comparison against that baseline as incomplete.

## Reference-version instruction counts

The same unchanged DevKit benchmark and 1% tolerance passed on
PHP 8.4.28, using official docker-library/php 8.4.28-cli-trixie Linux
amd64 layer `sha256:c558b4229e0d1fb50d526c6552e76810c9b42e326f0005be539149a496e6fdd7`
and Valgrind 3.24.0. Candidate `22d149e1ac2310848f0691b0cb64c39c43032663`
produced identical counts under both dependency resolutions:

| Lane | Committed baseline | Both resolutions | Change |
| --- | ---: | ---: | ---: |
| async-pool / OPcache | 11,370,092 | 11,096,085 | -2.41% |
| async-pool / JIT | 8,588,405 | 8,453,399 | -1.57% |
| async-retry / OPcache | 4,538,099 | 4,377,092 | -3.55% |
| async-retry / JIT | 3,799,423 | 3,677,416 | -3.21% |

All four lanes reported zero GC runs and PASS. No recalibration is
proposed.

## Remaining admission work

The compatibility increment does not resolve the existing exception
deprecations and multi-code classes scheduled for 6.0 in ADR-013 and
ADR-014. It does not assert new G1–G6 admission. In particular, the current release mutation and coverage evidence, the full independent security gate and maintainer review remain
required. The historical quality records remain unchanged.
