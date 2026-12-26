# Roadmap

**v0.1** (the free scope in SPEC §7, and every **v0.1** row of the parity table in SPEC §4). The planner fills this repo's queue with `ready` issues from SPEC.md; the developer takes the highest-priority, then oldest, pickable one (factory DECISIONS rows 90, 94 and 108).

**Build order:** Milestone 1: `Lifecycle` and the lab (§12). Then the components of §9 in their listed order, each with the tests for the features it serves (§8): the logic before the screen that shows it. The admin screen, REST and WP-CLI follow the components they call. Copy diagnostics, the privacy tools, uninstall and the multisite suite come last. Anything in §6 Must never is tested in the same PR as the component it constrains.

**Then: v0.2** (SPEC §7 "Added in v0.2" and every **v0.2** row of the parity table in SPEC §4: F7, the PO number in the REST API). v0.2 issues do not wait for the v0.1 release; they follow the v0.1 milestones in the build order.

**Build order, v0.2:** (1) `RestFields` with `RestFieldsTest`, after `PoNumber` and `OrderMeta` exist (it calls both); (2) the Playwright `rest-orders.spec` and the REST budget test; (3) the readme and the hooks documentation for the new field. The open questions 5 and 6 in SPEC §15 are settled in step 1.

**Next:** feedback from the first users, then the rest of the **later** list (the invoice postal address waits for a decision), then the Pro candidates in SPEC §7 (in the Pro repo, once v0.1 ships).
