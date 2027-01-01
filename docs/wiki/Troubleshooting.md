One entry per symptom, as you meet it: the message or behavior, its cause, and the fix.

- [A collection that lists its blueprints fails](#a-collection-that-lists-its-blueprints-fails)
- [A provider has no profile](#a-provider-has-no-profile)
- [A provider is missing from the Find a Doc API](#a-provider-is-missing-from-the-find-a-doc-api)
- [Fixed](#fixed)

## A collection that lists its blueprints fails

The Control Panel shows an error for a clinical collection, and the log holds:

```text
Undefined array key 0
```

**Cause:** the host does not carry the `statamic-blueprint-namespace-slash` patch for `statamic/cms`, which the add-on needs to serve its blueprints from its own directories.

**Fix:** require `uams-web/patches-statamic-cms` in the host and list the patch in the host's patch configuration, as the README describes under Host requirements.

## A provider has no profile

`provider/{slug}` on `health` does not show the person.

**Cause:** the person does not meet `clinical_provider_profile`: a rule in `base` fails, or neither path passes. A person with no published clinical location never qualifies, a scheduled location counts only from its date, and a location marked "Editors Only" does not count.

**Fix:** work through the steps in the [Task guide](Task-guide.md). A location whose date has just passed takes effect within the `location_date_refresh.cron` interval, fifteen minutes by default.

## A provider is missing from the Find a Doc API

The profile shows, but `/api/v1/find-a-doc/providers` does not list the person.

**Cause:** one of these:

- The person is marked "Editors Only".
- The person is not searchable: they are marked separated and today falls between the separation start and end dates, or the deprecated `hidden_from_provider_list_query` value is on.
- The entry's status is not published: a dated collection can leave a future or past entry out although its publish switch is on.
- The eligible-provider index is cached for `find_a_doc_api.index_cache_ttl` seconds, `300` by default, so a change has not appeared yet.

**Fix:** correct the entry. For the cache, wait for it to expire, or set `FIND_A_DOC_API_INDEX_CACHE_TTL` to `0` on an environment where the delay is a problem.

## Fixed

Problems fixed in a release stay here, with the release that fixed them, instead of being deleted. None yet.
