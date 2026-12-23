# Legacy development QA — disabled

Each snapshot has a .txt suffix and stops before loading dependencies or
running the original body. Do not deploy, import or execute these files.
Access details are redacted. Fixture identifiers are historical evidence only.
See [current QA](../../../tests/README.md).

| Former tests | Reason for retirement |
| --- | --- |
| atomic-fragment staging, acceptance, variants, policy and probe | Temporary Loop documents, probe and session setup specific to the former site |
| elementor-434 staging, classic and restore check | Vendor swaps, observers and rollback tied to one pair and directory |
| elementor-fragment admin-control, purge and excerpt | Former harness, privileged user or document assumptions |
| fragment-cache access, preview and build verification | Site-specific accounts, sessions, revisions, probes and cleanup |
| fragment-cache access-package | Rebuilt an existing ZIP from a stale manifest. Use current packaging rules instead. |
| fragment-cache generic, nav, root, optin and en-compare | Fixed menus, languages, URLs, old transport or dependent runs, including races and uncontrolled browser traffic |

Retain the assertions as design references. Recreate only the relevant
scenario with scoped fixtures, explicit site PHP and current request limits.
