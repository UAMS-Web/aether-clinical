A provider should appear on the `health` site with a clinical profile and in the Find a Doc API, and does not yet.

## Steps

1. Open the person in the `people` collection and confirm the base rules hold: `uams_worker_query` is on, `uams_worker_subtype` is `employee`, `uams_employee_subtype` is `regular`, `trainee_type` is none of `resident`, `intern`, `student` or `fellow` (a fellow with a faculty appointment, a role title with a title and a department, passes), `clinical_role_query` and `direct_patient_care_query` are on, and `clinical_profile_disable_query` is not on.
2. Add at least one entry to `clinical_locations` on the person, and publish that location. A scheduled location counts from its date.
3. Satisfy one of the three paths: `appointments_query` and `appointments_individual_query` are both on; a linked published location that is not marked "Editors Only" is set, by a Super Admin, to every provider (or to treatment team members, for a person marked as on a treatment team); or `credentials` holds a clinical credential (`md`, `do`, `dpm`, `od`, `dds`, `dmd` or `cnm`, in either slug form listed in the file).
4. Save the person. The profile shows at `provider/{slug}` on `health`.
5. Request `/api/v1/find-a-doc/providers` and confirm the provider is listed. The list is cached, so a change appears after at most `find_a_doc_api.index_cache_ttl` seconds.

## Reference

- [Reference](Reference.md): `clinical_provider_profile` (the eligibility rules and the scheduled location refresh) and `find_a_doc_api` (the cache and rate limit).

## Link a location to its building

A location should show on the map at its building's main entrance, and does not.

1. Open the location in `clinical_locations` and confirm it is standalone: "Is this location contained within a larger facility" is No. A location that is only part of a building is contained instead, and names the building in **Facility**.
2. Choose the building in **Coterminous Building**, which lists `building` entries only. Use it only when the location takes up the whole building.
3. Save. The profile map moves to the building's main entrance, or to the building's own map point when no entrance is flagged main; with neither, the location's own pin stays.

## Narrow a list of providers, locations or resources

1. On the list, type a search or choose filters, and select **Apply** or the search button. The results change below the filters' choices without the page reloading.
2. To reorder, choose an order and select **Sort**. To drop one filter, select the **&times;** beside it; **Reset** drops them all.
3. Copy the address to save or share the list as it is shown.

## Sort locations by distance

A visitor wants the locations nearest to them first.

1. On the locations archive, narrow the list with the search or the filters if wanted, and select **Apply**.
2. Select **Sort by distance**, and allow the browser's location prompt.
3. The matching locations are listed nearest first, 12 to a page, with **Previous** and **Next**. Selecting **Apply**, **Sort** or **Reset** again, or reloading, returns to the order by name.

With no position (the prompt is declined, or the browser cannot find one), or when the full list cannot be loaded, the list keeps its order by name and says so. The button is not shown in a browser that has no location support, or with JavaScript off.

## Make a tile that links to a filtered resources list

The resources list should open with a tile that leads to one category, and has none.

1. Open the list in the browser, choose the filter, and copy the address. Each filtered view has its own, such as one ending in `?type=video`.
2. Edit the page the `clinical_resources` collection is on, and confirm it uses the `clinical_resources/index` template.
3. Add a "Stacked Image and Text" block for a card with an image, or a "Link List" block for links without one, and give each item the copied address.
4. Save. The tiles show above the list on its unfiltered first page.

## Write the text of an area of expertise

An area of expertise needs the text at the top of its page.

1. Open the area in `clinical_expertise`.
2. Write the text in **Content**. Start its headings at Heading 2.
3. Save. The text shows at the top of the area's page, below "Also called".

**Page Builder**, below it, is for the area's later main page. Blocks added there are not shown yet. A landing page or basic page under an area is not affected.
