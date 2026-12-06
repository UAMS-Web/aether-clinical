Written against v0.4.3.

By the end of this page the site will list areas of expertise from a Find a Doc block on a page, and a provider will have a clinical profile at `provider/{slug}` on the `health` site.

It assumes the add-on is installed (see [Installation (README)](https://github.com/UAMS-Web/aether-clinical#installation)) in a host that runs `aether-people` v0.9.0 or later, carries the `statamic-blueprint-namespace-slash` patch, and keeps its own `uamsweb_common` fieldsets.

## 1. Find the clinical blueprints

Open the Control Panel and look under Collections. The add-on supplies the blueprints for `clinical_conditions`, `clinical_expertise`, `clinical_locations`, `clinical_resources`, `clinical_services`, `clinical_specializations` and `patient_types`.

**Note:** if a collection that lists its blueprints fails with "Undefined array key 0", the host is missing the patch named in the README under Host requirements.

## 2. Add a block to a page

Edit a page that uses the page builder and add a block from the `uams_health` group. Four blocks are offered: Areas of Expertise, Clinical Resources, Locations and Providers. Each one shows a filtered list of its entries. Save the page and view it on the site.

## 3. Give a provider a profile

Edit a person in the `people` collection. The add-on adds the provider fields to the `person` blueprint, among them `expertise`, `clinical_locations` and `service_line`. A person who meets the eligibility rules and has at least one published clinical location gets the profile at `provider/{slug}` on the `health` site. The [Task guide](Task-guide.md) lists the rules.

## Go further

- [Task guide](Task-guide.md): make a provider eligible for a profile and appear in the Find a Doc API.
- [Reference](Reference.md): every setting, tag, block and route.
