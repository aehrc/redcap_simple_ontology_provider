<?php

namespace AEHRC\SimpleOntologyExternalModule;

use PHPUnit\Framework\TestCase;

final class SimpleOntologyExternalModuleTest extends TestCase
{
    private SimpleOntologyExternalModule $module;

    protected function setUp(): void
    {
        \OntologyManager::resetForTests();
        \ExternalModules\ExternalModules::resetForTests();
        $this->module = new SimpleOntologyExternalModule();
        // Every normal field-rendering/search/settings-save entry point this
        // module exposes runs inside an actual project (a field can't exist
        // outside one) - default the fake's ambient project context to
        // reflect that. Tests exercising the one exception - a system-level
        // (Control Center) settings save, which has no project context at
        // all - override this back to null/empty explicitly.
        $this->module->currentProjectId = '1';
        \REDCap::$getDataDictionaryCallCount = 0;
        \REDCap::$dataDictionary = [];
        unset($_GET['field'], $_GET['pid']);
        $GLOBALS['Proj'] = null;
    }

    /** Raw site-category-list sub-setting row, matching the real config.json keys. */
    private function siteCategory(array $overrides = []): array
    {
        return array_merge([
            'site-category' => 'test-cat',
            'site-name' => 'Test Category',
            'site-search-type' => 'word',
            'site-return-no-result' => false,
            'site-no-result-label' => '',
            'site-no-result-code' => '',
            'site-values-type' => 'bar',
            'site-values' => "C1|Display One\nC2|Display Two",
        ], $overrides);
    }

    // --- registration with OntologyManager ---

    public function testCreatingTheModuleRegistersNothing(): void
    {
        $this->assertSame([], \OntologyManager::getOntologyManager()->providers);
    }

    public function testEveryPageHookRegistersTheProviderOnce(): void
    {
        $this->module->redcap_every_page_before_render(1);
        $this->module->redcap_every_page_before_render(1);

        $this->assertSame(
            [$this->module->getServicePrefix() => $this->module],
            \OntologyManager::getOntologyManager()->providers
        );
    }

    // --- getLabelForValue() ---
    // Regression coverage for GitHub issue #11: array_key_exists($value, $values)
    // checked numeric array indices, not codes, so the lookup never matched and
    // every imported/API-set value silently lost its display label.

    public function testGetLabelForValueReturnsConfiguredDisplayForBarType(): void
    {
        $this->module->subSettings['site-category-list'] = [$this->siteCategory()];

        $label = $this->module->getLabelForValue('test-cat', 'C1');

        $this->assertSame('Display One', $label);
    }

    public function testGetLabelForValueReturnsConfiguredDisplayForJsonType(): void
    {
        $this->module->subSettings['site-category-list'] = [$this->siteCategory([
            'site-values-type' => 'json',
            'site-values' => json_encode([
                ['code' => 'C1', 'display' => 'Display One'],
                ['code' => 'C2', 'display' => 'Display Two'],
            ]),
        ])];

        $label = $this->module->getLabelForValue('test-cat', 'C2');

        $this->assertSame('Display Two', $label);
    }

    public function testGetLabelForValueFallsBackToRawValueWhenNotFound(): void
    {
        $this->module->subSettings['site-category-list'] = [$this->siteCategory()];

        $label = $this->module->getLabelForValue('test-cat', 'does-not-exist');

        $this->assertSame('does-not-exist', $label);
    }

    public function testGetLabelForValueResolvesPreviouslyDeactivatedBarEntry(): void
    {
        // README's "Active flag" section: a deactivated entry (leading '!')
        // is still a member of the ontology and must resolve to its label
        // if a record already holds that value from before it was
        // deactivated - getLabelForValue() never stripped the '!' marker
        // that searchOntology() does, so the code map was keyed by '!col'
        // instead of 'col' and this always fell through to the raw code.
        $this->module->subSettings['site-category-list'] = [$this->siteCategory([
            'site-values-type' => 'bar',
            'site-values' => "coo|Cooper Derricks\n!col|Morty Cole",
        ])];

        $label = $this->module->getLabelForValue('test-cat', 'col');

        $this->assertSame('Morty Cole', $label);
    }

    public function testGetLabelForValueResolvesPreviouslyDeactivatedListEntry(): void
    {
        $this->module->subSettings['site-category-list'] = [$this->siteCategory([
            'site-values-type' => 'list',
            'site-values' => "Active One\n!Inactive One",
        ])];

        $label = $this->module->getLabelForValue('test-cat', 'Inactive One');

        $this->assertSame('Inactive One', $label);
    }

    // --- searchOntology() ---

    public function testSearchOntologyReturnsEmptyForUnknownCategoryWithoutWarning(): void
    {
        $this->module->subSettings['site-category-list'] = [$this->siteCategory()];

        $results = $this->module->searchOntology('does-not-exist', 'display', 20);

        $this->assertSame([], $results);
    }

    public function testSearchOntologyMatchesByWordAcrossDisplayText(): void
    {
        $this->module->subSettings['site-category-list'] = [$this->siteCategory([
            'site-values-type' => 'bar',
            'site-values' => "C1|Heart failure\nC2|Kidney failure\nC3|Broken arm",
        ])];

        $results = $this->module->searchOntology('test-cat', 'failure', 20);

        $this->assertCount(2, $results);
        $this->assertArrayHasKey('C1', $results);
        $this->assertArrayHasKey('C2', $results);
        $this->assertArrayNotHasKey('C3', $results);
    }

    // --- return-all ---
    // Without this option, an entry matching none of the search words is
    // dropped entirely - fine for a large list, but for a short,
    // fully-enumerated one (e.g. a frequency scale) it means a user must
    // already know a value's exact wording to find it at all.

    public function testSearchOntologyReturnAllIncludesNonMatchingEntriesRankedAfterMatches(): void
    {
        $this->module->subSettings['site-category-list'] = [$this->siteCategory([
            'site-values-type' => 'bar',
            'site-values' => "C1|Never\nC2|Rarely\nC3|Weekly",
            'site-return-all' => true,
        ])];

        $results = $this->module->searchOntology('test-cat', 'week', 20);

        // 'week' only matches "Weekly" - it must sort first despite not
        // being the first entry configured, with the rest keeping their
        // original relative order after it.
        $this->assertSame(['C3', 'C1', 'C2'], array_keys($results));
    }

    public function testSearchOntologyWithoutReturnAllStillDropsNonMatches(): void
    {
        // Same config as above but return-all unset - the pre-existing
        // "must textually match" behavior must be unaffected.
        $this->module->subSettings['site-category-list'] = [$this->siteCategory([
            'site-values-type' => 'bar',
            'site-values' => "C1|Never\nC2|Rarely\nC3|Weekly",
        ])];

        $results = $this->module->searchOntology('test-cat', 'week', 20);

        $this->assertSame(['C3'], array_keys($results));
    }

    public function testSearchOntologyReturnAllStillExcludesHiddenAndInactiveEntries(): void
    {
        // A search term matching nothing would exclude every entry with or
        // without return-all, which wouldn't actually prove hide-choice/
        // inactive exclusion survives return-all specifically - so C3 here
        // matches nothing but must still appear (via return-all), while C1
        // (hidden) and C2 (inactive) must not, despite return-all's "show
        // everything" default.
        $this->module->subSettings['site-category-list'] = [$this->siteCategory([
            'site-values-type' => 'bar',
            'site-values' => "C1|Never\n!C2|Inactive\nC3|Rarely",
            'site-return-all' => true,
        ])];
        $_GET['field'] = 'my_field';
        $project = new \Project();
        $project->metadata['my_field']['misc'] = "@HIDECHOICE='C1'";
        $GLOBALS['Proj'] = $project;

        $results = $this->module->searchOntology('test-cat', 'nomatch', 20);

        $this->assertSame(['C3'], array_keys($results));
    }

    // --- priority-codes ---
    // Codes listed here sort ahead of any other match, in the order listed -
    // unlike advanced_fhir_ontology_provider's/redcap_fhir_ontology_provider's
    // priority-codes, there's no extra-fetch/max-fetch concept needed here,
    // since this module's values are always fully local already.

    public function testSearchOntologyPriorityCodesSortFirstInListedOrder(): void
    {
        $this->module->subSettings['site-category-list'] = [$this->siteCategory([
            'site-values-type' => 'bar',
            'site-values' => "C1|Weekly\nC2|Monthly\nC3|Daily",
            'site-priority-codes' => "C3\nC1",
        ])];

        // All three match "ly" - priority order (C3, C1) must win over the
        // otherwise-configured order, with non-priority C2 last.
        $results = $this->module->searchOntology('test-cat', 'ly', 20);

        $this->assertSame(['C3', 'C1', 'C2'], array_keys($results));
    }

    public function testSearchOntologyPriorityCodesDoNotForceInNonMatchingEntriesWithoutReturnAll(): void
    {
        // Listing a code as priority does not, by itself, make it appear -
        // it only re-sorts among entries that already qualify (a real match,
        // or return-all's "show everything").
        $this->module->subSettings['site-category-list'] = [$this->siteCategory([
            'site-values-type' => 'bar',
            'site-values' => "C1|Weekly\nC2|Monthly",
            'site-priority-codes' => "C1",
        ])];

        $results = $this->module->searchOntology('test-cat', 'month', 20);

        $this->assertSame(['C2'], array_keys($results));
    }

    public function testSearchOntologyPriorityCodesCombinedWithReturnAll(): void
    {
        $this->module->subSettings['site-category-list'] = [$this->siteCategory([
            'site-values-type' => 'bar',
            'site-values' => "C1|Weekly\nC2|Monthly",
            'site-return-all' => true,
            'site-priority-codes' => "C2",
        ])];

        // Search term matches C1 ("week") but C2 is the priority code - it
        // must still sort first even though it doesn't match the term.
        $results = $this->module->searchOntology('test-cat', 'week', 20);

        $this->assertSame(['C2', 'C1'], array_keys($results));
    }

    public function testSearchOntologyPriorityCodesUnlistedCodeIgnoredWithoutError(): void
    {
        $this->module->subSettings['site-category-list'] = [$this->siteCategory([
            'site-values-type' => 'bar',
            'site-values' => "C1|Weekly",
            'site-priority-codes' => "does-not-exist",
        ])];

        $results = $this->module->searchOntology('test-cat', 'week', 20);

        $this->assertSame(['C1'], array_keys($results));
    }

    public function testSearchOntologyPriorityCodesMatchDespiteIncidentalWhitespaceInValues(): void
    {
        // BREAKING CHANGE regression: a code with a stray leading/trailing
        // space (easy to introduce pasting from a spreadsheet) used to be
        // stored and compared verbatim, silently breaking priority-codes'
        // (and @HIDECHOICE's) strict match against a cleanly-typed code list.
        // parseCategoryValues() now trims the code.
        $this->module->subSettings['site-category-list'] = [$this->siteCategory([
            'site-values-type' => 'bar',
            'site-values' => " C1 |Weekly\nC2|Monthly",
            'site-return-all' => true,
            'site-priority-codes' => "C1",
        ])];

        // C2 matches "month"; C1 does not - it must still sort first, and
        // its stored/returned code must be the trimmed "C1", not " C1 ".
        $results = $this->module->searchOntology('test-cat', 'month', 20);

        $this->assertSame(['C1', 'C2'], array_keys($results));
    }

    public function testSearchOntologyFiltersInactiveEntries(): void
    {
        $this->module->subSettings['site-category-list'] = [$this->siteCategory([
            'site-values-type' => 'list',
            'site-values' => "Active One\n!Inactive One",
        ])];

        $results = $this->module->searchOntology('test-cat', 'One', 20);

        $this->assertArrayHasKey('Active One', $results);
        $this->assertArrayNotHasKey('Inactive One', $results);
    }

    public function testSearchOntologyBarTypeRowWithoutDelimiterDoesNotWarnOrReturnNullDisplay(): void
    {
        // A bar-type row with no '|' has nothing left after popping the code
        // - previously this produced display => null, reaching
        // skip_accents()/htmlentities() with null and warning on PHP 8.1+.
        $this->module->subSettings['site-category-list'] = [$this->siteCategory([
            'site-values-type' => 'bar',
            'site-values' => "onlycode",
        ])];

        $results = $this->module->searchOntology('test-cat', 'onlycode', 20);

        $this->assertSame('onlycode', $results['onlycode']);
    }

    public function testSearchOntologyListTypeEntriesDoNotWarnOnMissingSynonyms(): void
    {
        // 'list'-type entries are built without a 'synonyms' key at all, but
        // searchOntology() reads $val['synonyms'] unconditionally for every
        // entry regardless of type - previously an undefined-array-key warning
        // on every search against a 'list'-type category.
        $this->module->subSettings['site-category-list'] = [$this->siteCategory([
            'site-values-type' => 'list',
            'site-values' => "Heart failure\nKidney failure",
        ])];

        $results = $this->module->searchOntology('test-cat', 'failure', 20);

        $this->assertCount(2, $results);
    }

    public function testSearchOntologyMinimalJsonEntriesDoNotWarnOnMissingOptionalFields(): void
    {
        // 'active' and 'synonyms' are documented as optional for the json
        // format - this is the module's own basic README example shape, with
        // neither field present.
        $this->module->subSettings['site-category-list'] = [$this->siteCategory([
            'site-values-type' => 'json',
            'site-values' => json_encode([
                ['code' => 'C1', 'display' => 'Heart failure'],
                ['code' => 'C2', 'display' => 'Kidney failure'],
            ]),
        ])];

        $results = $this->module->searchOntology('test-cat', 'failure', 20);

        $this->assertCount(2, $results);
    }

    public function testSearchOntologyReturnsRawUnescapedCodeAndDisplay(): void
    {
        // Regression coverage for GitHub issue #5: escaping the code/display
        // here meant an escaped code (e.g. "Child&#039;s Nervous System")
        // was saved into the record verbatim, since REDCap core's
        // web_service_auto_suggest.php only ever reverses HTML-escaping
        // (label_decode()) on the label, never on the value/code. REDCap's
        // own built-in BioPortalOntologyProvider returns both fields raw for
        // the same reason - label_decode()/filter_tags() in core are the
        // actual sanitization boundary.
        $this->module->subSettings['site-category-list'] = [$this->siteCategory([
            'site-values-type' => 'list',
            'site-values' => "Child's Nervous System",
        ])];

        $results = $this->module->searchOntology('test-cat', 'Nervous', 20);

        $this->assertArrayHasKey("Child's Nervous System", $results);
        $this->assertSame("Child's Nervous System", $results["Child's Nervous System"]);
    }

    public function testSearchOntologyReturnsConfiguredFallbackWhenBelowResultLimit(): void
    {
        // Note the actual semantics here: "fewer results than the requested
        // limit", not "zero results" (different from the FHIR-backed modules).
        $this->module->subSettings['site-category-list'] = [$this->siteCategory([
            'site-values-type' => 'bar',
            'site-values' => "C1|Heart failure",
            'site-return-no-result' => true,
            'site-no-result-label' => 'No Results Found',
            'site-no-result-code' => '_NRF_',
        ])];

        $results = $this->module->searchOntology('test-cat', 'failure', 20);

        $this->assertArrayHasKey('C1', $results);
        $this->assertArrayHasKey('_NRF_', $results);
        $this->assertSame('No Results Found', $results['_NRF_']);
    }

    // --- getHideChoice() ---
    // Regression coverage for a missing-`global $Proj` performance bug: the
    // same pattern is also present in both FHIR-backed ontology modules'
    // getHideChoice() as of this writing - see ontology-provider-testing-framework's
    // tasks.md.

    public function testGetHideChoiceUsesInMemoryProjectMetadataWithoutReloadingDictionary(): void
    {
        $project = new \Project();
        $project->project_id = '42';
        $project->metadata['my_field']['misc'] = "@HIDECHOICE='C1,C2'";
        $GLOBALS['Proj'] = $project;
        $_GET['field'] = 'my_field';
        $_GET['pid'] = '42';

        $hidden = $this->module->getHideChoice();

        $this->assertSame(['C1', 'C2'], $hidden);
        $this->assertSame(
            0,
            \REDCap::$getDataDictionaryCallCount,
            'the in-memory $Proj fast path should have been used, not the full dictionary reload'
        );
    }

    public function testGetHideChoiceFallsBackToDataDictionaryWhenProjNotAvailable(): void
    {
        $_GET['field'] = 'my_field';
        $_GET['pid'] = '42';

        $hidden = $this->module->getHideChoice();

        $this->assertSame([], $hidden);
        $this->assertSame(1, \REDCap::$getDataDictionaryCallCount);
    }

    public function testGetHideChoiceFastPathReadsMiscKeyNotFieldAnnotationKey(): void
    {
        // Regression: $Proj->metadata[$field] stores the annotation under the
        // raw DB column name 'misc', unlike getDataDictionary()'s array (which
        // normalises it to 'field_annotation'). An earlier version of this
        // fast path read 'field_annotation' here too, so it silently returned
        // no annotation - and therefore no hidden codes - for every real
        // request, despite the annotation genuinely being present.
        $project = new \Project();
        $project->project_id = '42';
        $project->metadata['my_field']['misc'] = "@HIDECHOICE='A'";
        $GLOBALS['Proj'] = $project;
        $_GET['field'] = 'my_field';
        $_GET['pid'] = '42';

        $hidden = $this->module->getHideChoice();

        $this->assertSame(['A'], $hidden);
        $this->assertSame(0, \REDCap::$getDataDictionaryCallCount);
    }

    public function testGetHideChoiceFallsBackToDataDictionaryWhenProjMismatchesRequestedPid(): void
    {
        $project = new \Project();
        $project->project_id = '17'; // a different project than requested
        $project->metadata['my_field']['misc'] = "@HIDECHOICE='WRONG'";
        $GLOBALS['Proj'] = $project;
        \REDCap::$dataDictionary = ['my_field' => ['field_annotation' => "@HIDECHOICE='A'"]];
        $_GET['field'] = 'my_field';
        $_GET['pid'] = '42';

        $hidden = $this->module->getHideChoice();

        $this->assertSame(['A'], $hidden);
        $this->assertSame(1, \REDCap::$getDataDictionaryCallCount);
    }

    // --- @SIMPLE-ONTOLOGY-HIDECHOICE ---
    // A second, non-colliding tag name for the same purpose as @HIDECHOICE -
    // @HIDECHOICE is also REDCap's own built-in action tag (for a different
    // purpose, on real choice fields), so a module tag reusing that name can
    // never be registered in REDCap's own "@ Action Tags" popup.

    public function testGetHideChoiceRecognizesSimpleOntologyHideChoiceTag(): void
    {
        $project = new \Project();
        $project->metadata['my_field']['misc'] = "@SIMPLE-ONTOLOGY-HIDECHOICE='X,Y'";
        $GLOBALS['Proj'] = $project;
        $_GET['field'] = 'my_field';

        $hidden = $this->module->getHideChoice();

        $this->assertSame(['X', 'Y'], $hidden);
    }

    public function testGetHideChoiceMergesBothTagNamesWhenBothPresent(): void
    {
        $project = new \Project();
        $project->metadata['my_field']['misc'] = "@HIDECHOICE='A' @SIMPLE-ONTOLOGY-HIDECHOICE='B'";
        $GLOBALS['Proj'] = $project;
        $_GET['field'] = 'my_field';

        $hidden = $this->module->getHideChoice();

        $this->assertSame(['A', 'B'], $hidden);
    }

    // --- getOnlineDesignerSection() ---
    // Regression coverage for the js/online-designer.js extraction: this
    // method's heredoc was never exercised by any test before, so a broken
    // interpolation or an inline <script> creeping back in would only have
    // been caught by a manual browser check.

    public function testOnlineDesignerSectionLoadsExtractedJsFileNotInlineScript(): void
    {
        $html = $this->module->getOnlineDesignerSection();

        $this->assertStringContainsString('<script src="FAKE_MODULE_URL/js/online-designer.js"></script>', $html);
        $this->assertStringNotContainsString('function SIMPLE_ontology_changed', $html);
    }

    public function testOnlineDesignerSectionListsConfiguredCategories(): void
    {
        $this->module->subSettings['site-category-list'] = [$this->siteCategory([
            'site-category' => 'cat1',
            'site-name' => 'Category One',
        ])];

        $html = $this->module->getOnlineDesignerSection();

        $this->assertStringContainsString("<option value='cat1'>Category One</option>", $html);
    }

    // --- findStaleCacheEntries() / applyCacheRefresh() ---
    // aehrc/redcap_simple_ontology_provider#10: redcap_web_service_cache is
    // never updated when a category's values change, so existing records
    // keep showing the old display. These cover the diff/apply logic that
    // lets a project or control-center page correct it - see
    // openspec/changes/simple-ontology-cache-refresh/design.md.

    /** Raw project-category-list sub-setting row, matching the real config.json keys. */
    private function projectCategory(array $overrides = []): array
    {
        return array_merge([
            'project-category' => 'test-cat',
            'project-name' => 'Test Category',
            'project-search-type' => 'word',
            'project-return-no-result' => false,
            'project-no-result-label' => '',
            'project-no-result-code' => '',
            'project-values-type' => 'bar',
            'project-values' => "C1|Display One\nC2|Display Two",
        ], $overrides);
    }

    private function cacheRow($projectId, $category, $value, $label, $service = 'SIMPLE'): array
    {
        return ['project_id' => $projectId, 'service' => $service, 'category' => $category, 'value' => $value, 'label' => $label];
    }

    public function testFindStaleCacheEntriesProjectScopeOnlyDiffsRowsForGivenProject(): void
    {
        $this->module->subSettings['project-category-list'] = [$this->projectCategory()];
        \ExternalModules\AbstractExternalModule::$webServiceCache = [
            $this->cacheRow('42', 'test-cat', 'C1', 'Old Display One'),
            $this->cacheRow('99', 'test-cat', 'C1', 'Some Other Projects Old Label'),
        ];

        $result = $this->module->findStaleCacheEntries('test-cat', '42');

        $this->assertCount(1, $result['stale']);
        $this->assertSame('42', $result['stale'][0]['project_id']);
        $this->assertSame('C1', $result['stale'][0]['value']);
        $this->assertSame('Old Display One', $result['stale'][0]['old_label']);
        $this->assertSame('Display One', $result['stale'][0]['new_label']);
        $this->assertSame([], $result['skippedProjects']);
    }

    public function testFindStaleCacheEntriesSystemScopeSkipsProjectThatOverridesCategory(): void
    {
        $this->module->subSettings['site-category-list'] = [$this->siteCategory([
            'site-category' => 'shared-cat',
            'site-values' => "C1|System Display One",
        ])];
        \ExternalModules\AbstractExternalModule::$webServiceCache = [
            $this->cacheRow('1', 'shared-cat', 'C1', 'Old System Label'),
            $this->cacheRow('2', 'shared-cat', 'C1', 'Old Overridden Label'),
        ];

        // Project 2 has defined its own project-level category with the same name.
        $this->setProjectSubSettingsFor('2', 'project-category-list', [$this->projectCategory([
            'project-category' => 'shared-cat',
            'project-values' => "C1|Project Overridden Display",
        ])]);

        $result = $this->module->findStaleCacheEntries('shared-cat', null);

        $this->assertCount(1, $result['stale']);
        $this->assertSame('1', $result['stale'][0]['project_id']);
        $this->assertSame('System Display One', $result['stale'][0]['new_label']);

        $this->assertCount(1, $result['skippedProjects']);
        $this->assertSame('2', $result['skippedProjects'][0]['project_id']);
    }

    public function testFindStaleCacheEntriesExcludesCodeNoLongerInCategoryDefinition(): void
    {
        $this->module->subSettings['project-category-list'] = [$this->projectCategory([
            'project-values' => "C1|Display One",
        ])];
        \ExternalModules\AbstractExternalModule::$webServiceCache = [
            $this->cacheRow('42', 'test-cat', 'C1', 'Old Display One'),
            $this->cacheRow('42', 'test-cat', 'removed-code', 'Whatever It Used To Say'),
        ];

        $result = $this->module->findStaleCacheEntries('test-cat', '42');

        $this->assertCount(1, $result['stale']);
        $this->assertSame('C1', $result['stale'][0]['value']);
    }

    public function testFindStaleCacheEntriesExcludesEntryWhoseLabelAlreadyMatches(): void
    {
        $this->module->subSettings['project-category-list'] = [$this->projectCategory()];
        \ExternalModules\AbstractExternalModule::$webServiceCache = [
            $this->cacheRow('42', 'test-cat', 'C1', 'Display One'),
        ];

        $result = $this->module->findStaleCacheEntries('test-cat', '42');

        $this->assertSame([], $result['stale']);
    }

    public function testApplyCacheRefreshUpdatesCacheAndReturnsWhatChanged(): void
    {
        $this->module->subSettings['project-category-list'] = [$this->projectCategory()];
        \ExternalModules\AbstractExternalModule::$webServiceCache = [
            $this->cacheRow('42', 'test-cat', 'C1', 'Old Display One'),
        ];

        $updated = $this->module->applyCacheRefresh('test-cat', '42', [
            ['project_id' => '42', 'value' => 'C1'],
        ]);

        $this->assertCount(1, $updated);
        $this->assertSame('Display One', $updated[0]['new_label']);
        $this->assertSame('Display One', \ExternalModules\AbstractExternalModule::$webServiceCache[0]['label']);
    }

    public function testApplyCacheRefreshReDerivesLabelAtApplyTimeRatherThanTrustingCallerSnapshot(): void
    {
        // The category changes again between "preview" and "apply" - apply
        // must write what's true now, not whatever the (now stale) preview said.
        $this->module->subSettings['project-category-list'] = [$this->projectCategory([
            'project-values' => "C1|Brand New Display",
        ])];
        \ExternalModules\AbstractExternalModule::$webServiceCache = [
            $this->cacheRow('42', 'test-cat', 'C1', 'Old Display One'),
        ];

        // Caller passes a stale/fabricated old_label/new_label - applyCacheRefresh must ignore them.
        $updated = $this->module->applyCacheRefresh('test-cat', '42', [
            ['project_id' => '42', 'value' => 'C1', 'old_label' => 'Old Display One', 'new_label' => 'A Value The Caller Made Up'],
        ]);

        $this->assertSame('Brand New Display', $updated[0]['new_label']);
        $this->assertSame('Brand New Display', \ExternalModules\AbstractExternalModule::$webServiceCache[0]['label']);
    }

    public function testApplyCacheRefreshDoesNotUpdateEntryNoLongerStale(): void
    {
        $this->module->subSettings['project-category-list'] = [$this->projectCategory()];
        \ExternalModules\AbstractExternalModule::$webServiceCache = [
            $this->cacheRow('42', 'test-cat', 'C1', 'Display One'),
        ];

        $updated = $this->module->applyCacheRefresh('test-cat', '42', [
            ['project_id' => '42', 'value' => 'C1'],
        ]);

        $this->assertSame([], $updated);
    }

    public function testApplyCacheRefreshLogsEachUpdatedRow(): void
    {
        $this->module->subSettings['project-category-list'] = [$this->projectCategory()];
        \ExternalModules\AbstractExternalModule::$webServiceCache = [
            $this->cacheRow('42', 'test-cat', 'C1', 'Old Display One'),
        ];

        $this->module->applyCacheRefresh('test-cat', '42', [
            ['project_id' => '42', 'value' => 'C1'],
        ]);

        $this->assertCount(1, \ExternalModules\AbstractExternalModule::$logEntries);
        $logged = \ExternalModules\AbstractExternalModule::$logEntries[0];
        $this->assertSame('test-cat', $logged['category']);
        $this->assertSame('C1', $logged['value']);
        $this->assertSame('Old Display One', $logged['old_label']);
        $this->assertSame('Display One', $logged['new_label']);
        $this->assertSame('42', $logged['project_id']);
    }

    // --- redcap_module_ajax() authorization ---

    public function testRedcapModuleAjaxRejectsControlCenterActionForNonSuperUser(): void
    {
        $this->module->subSettings['site-category-list'] = [$this->siteCategory()];
        \ExternalModules\ExternalModules::$isSuperUser = false;

        $response = $this->module->redcap_module_ajax('preview-cache-refresh', ['category' => 'test-cat'], null);

        $this->assertArrayHasKey('error', $response);
    }

    public function testRedcapModuleAjaxAllowsControlCenterActionForSuperUser(): void
    {
        $this->module->subSettings['site-category-list'] = [$this->siteCategory()];
        \ExternalModules\ExternalModules::$isSuperUser = true;

        $response = $this->module->redcap_module_ajax('preview-cache-refresh', ['category' => 'test-cat'], null);

        $this->assertArrayNotHasKey('error', $response);
    }

    public function testRedcapModuleAjaxRejectsProjectActionForUserWithoutModuleConfigurationRights(): void
    {
        $this->module->subSettings['project-category-list'] = [$this->projectCategory()];
        \ExternalModules\ExternalModules::$moduleConfigurationUserRights = [];

        $response = $this->module->redcap_module_ajax('preview-cache-refresh', ['category' => 'test-cat'], '42');

        $this->assertArrayHasKey('error', $response);
    }

    public function testRedcapModuleAjaxAllowsProjectActionForUserWithModuleConfigurationRights(): void
    {
        $this->module->subSettings['project-category-list'] = [$this->projectCategory()];
        \ExternalModules\ExternalModules::$moduleConfigurationUserRights = ['simple_ontology_provider' => true];

        $response = $this->module->redcap_module_ajax('preview-cache-refresh', ['category' => 'test-cat'], '42');

        $this->assertArrayNotHasKey('error', $response);
    }

    /** Loads a project-scoped sub-setting for a specific project id, independent of the current-context subSettings array. */
    private function setProjectSubSettingsFor($projectId, $key, array $rows): void
    {
        $this->module->projectSubSettingsByProject[$projectId][$key] = $rows;
    }

    // --- Save-time "you may need to refresh the cache" reminder ---
    // Regression coverage for a real bug hit while manually testing: saving
    // module settings from the Control Center (a system-level save, with no
    // project context at all) threw "The Project Id cannot be null!" from
    // deep inside the framework, because validateSettings()'s snapshot
    // unconditionally called getProjectCategories() - a project-scoped
    // settings lookup the real framework refuses to make with no project id
    // available. getSystemCategories() has no such restriction.

    /**
     * A full validateSettings() payload with every key the real save-settings
     * form always submits (per config.json), covering only $siteValues/
     * $projectValues as single-category lists for simplicity - callers pass
     * [] for whichever side has no categories.
     */
    private function settingsPayload(array $siteValues = [], array $projectValues = []): array
    {
        $blank = ['category' => [], 'name' => [], 'search-type' => [], 'return-no-result' => [],
            'no-result-label' => [], 'no-result-code' => [], 'values-type' => [], 'values' => []];
        $fill = function (array $overrides) use ($blank) {
            return array_merge($blank, $overrides);
        };
        $site = $fill($siteValues);
        $project = $fill($projectValues);
        return [
            'site-category' => $site['category'], 'site-name' => $site['name'],
            'site-search-type' => $site['search-type'], 'site-return-no-result' => $site['return-no-result'],
            'site-no-result-label' => $site['no-result-label'], 'site-no-result-code' => $site['no-result-code'],
            'site-values-type' => $site['values-type'], 'site-values' => $site['values'],
            'project-category' => $project['category'], 'project-name' => $project['name'],
            'project-search-type' => $project['search-type'], 'project-return-no-result' => $project['return-no-result'],
            'project-no-result-label' => $project['no-result-label'], 'project-no-result-code' => $project['no-result-code'],
            'project-values-type' => $project['values-type'], 'project-values' => $project['values'],
        ];
    }

    public function testValidateSettingsDoesNotThrowWhenSavedFromControlCenterWithNoProjectContext(): void
    {
        $this->module->currentProjectId = null;
        $this->module->subSettings['site-category-list'] = [$this->siteCategory()];

        $errors = $this->module->validateSettings($this->settingsPayload([
            'category' => ['test-cat'], 'name' => ['Test Category'],
            'return-no-result' => [false], 'values-type' => ['bar'], 'values' => ["C1|Display One"],
        ]));

        $this->assertSame('', $errors);
    }

    // --- validateSettings(): 'json' values-type code/display must be scalar ---
    // Regression coverage found during a final security review ahead of 1.0.0:
    // a JSON entry with a non-scalar 'code' passed isset()'s check but crashed
    // later (labelMapFor()/searchOntology() use it as an array key) with an
    // uncaught TypeError - reachable by any project designer, not just a
    // system admin. validateSettings() must reject it before it's ever saved.

    public function testValidateSettingsRejectsJsonValuesWithNonScalarCode(): void
    {
        $this->module->currentProjectId = null;
        $this->module->subSettings['site-category-list'] = [$this->siteCategory()];

        $errors = $this->module->validateSettings($this->settingsPayload([
            'category' => ['test-cat'], 'name' => ['Test Category'], 'return-no-result' => [false],
            'values-type' => ['json'], 'values' => ['[{"code":{"a":1},"display":"x"}]'],
        ]));

        $this->assertStringContainsString("'code' must be a string or number", $errors);
    }

    public function testValidateSettingsRejectsJsonValuesWithNonScalarDisplay(): void
    {
        $this->module->currentProjectId = null;
        $this->module->subSettings['site-category-list'] = [$this->siteCategory()];

        $errors = $this->module->validateSettings($this->settingsPayload([
            'category' => ['test-cat'], 'name' => ['Test Category'], 'return-no-result' => [false],
            'values-type' => ['json'], 'values' => ['[{"code":"C1","display":["x"]}]'],
        ]));

        $this->assertStringContainsString("'display' must be a string or number", $errors);
    }

    public function testValidateSettingsAcceptsWellFormedJsonValues(): void
    {
        $this->module->currentProjectId = null;
        $this->module->subSettings['site-category-list'] = [$this->siteCategory()];

        $errors = $this->module->validateSettings($this->settingsPayload([
            'category' => ['test-cat'], 'name' => ['Test Category'], 'return-no-result' => [false],
            'values-type' => ['json'], 'values' => ['[{"code":"C1","display":"Display One"}]'],
        ]));

        $this->assertSame('', $errors);
    }

    public function testRedcapModuleSaveConfigurationDoesNotThrowForSystemLevelSaveWithNoProjectContext(): void
    {
        $this->module->currentProjectId = null;
        $this->module->subSettings['site-category-list'] = [$this->siteCategory()];
        $this->module->validateSettings($this->settingsPayload([
            'category' => ['test-cat'], 'name' => ['Test Category'],
            'return-no-result' => [false], 'values-type' => ['bar'], 'values' => ["C1|Display One"],
        ]));

        // Simulate the value actually changing before redcap_module_save_configuration() runs.
        $this->module->subSettings['site-category-list'] = [$this->siteCategory(['site-values' => "C1|Changed Display"])];

        $this->module->redcap_module_save_configuration('');

        $this->assertSame(['test-cat'], $this->module->getCacheRefreshPending(null));
    }

    public function testSaveConfigurationFlagsCategoryWhoseValuesChanged(): void
    {
        $this->module->subSettings['project-category-list'] = [$this->projectCategory()];
        $this->module->validateSettings($this->settingsPayload([], [
            'category' => ['test-cat'], 'name' => ['Test Category'], 'return-no-result' => [false],
            'values-type' => ['bar'], 'values' => ["C1|Display One\nC2|Display Two"],
        ]));

        $this->module->subSettings['project-category-list'] = [$this->projectCategory([
            'project-values' => "C1|Display One Updated\nC2|Display Two",
        ])];

        $this->module->redcap_module_save_configuration('42');

        $this->assertSame(['test-cat'], $this->module->getCacheRefreshPending('42'));
    }

    public function testSaveConfigurationDoesNotFlagCategoryWhenValuesUnchanged(): void
    {
        $this->module->subSettings['project-category-list'] = [$this->projectCategory()];
        $this->module->validateSettings($this->settingsPayload([], [
            'category' => ['test-cat'], 'name' => ['Test Category'], 'return-no-result' => [false],
            'values-type' => ['bar'], 'values' => ["C1|Display One\nC2|Display Two"],
        ]));

        // No change to subSettings before the save-configuration hook runs.
        $this->module->redcap_module_save_configuration('42');

        $this->assertSame([], $this->module->getCacheRefreshPending('42'));
    }

    public function testApplyCacheRefreshClearsPendingReminderForCategory(): void
    {
        $this->module->subSettings['project-category-list'] = [
            $this->projectCategory(),
            $this->projectCategory(['project-category' => 'other-cat']),
        ];
        $this->module->setProjectSetting('cache-refresh-pending', json_encode(['test-cat', 'other-cat']), '42');

        $this->module->applyCacheRefresh('test-cat', '42', []);

        $this->assertSame(['other-cat'], $this->module->getCacheRefreshPending('42'));
    }

    public function testConfigurationSettingsInjectsReminderWhenCategoryPending(): void
    {
        $this->module->subSettings['project-category-list'] = [$this->projectCategory()];
        $this->module->setProjectSetting('cache-refresh-pending', json_encode(['test-cat']), '42');

        $settings = $this->module->redcap_module_configuration_settings('42', [
            ['key' => 'project-category-list', 'name' => 'List of Ontologies for the project'],
        ]);

        $this->assertSame('descriptive', $settings[0]['type']);
        $this->assertStringContainsString('test-cat', $settings[0]['name']);
        $this->assertSame('project-category-list', $settings[1]['key']);
    }

    /**
     * The real framework's getProjectSetting() falls back to the system value
     * of the same key, so the site list must not share the project key.
     */
    public function testProjectPendingIgnoresSiteLevelPending(): void
    {
        $this->module->setSystemSetting('system-cache-refresh-pending', json_encode(['site-cat']));

        $this->assertSame([], $this->module->getCacheRefreshPending('42'));
        $this->assertSame(['site-cat'], $this->module->getCacheRefreshPending(null));
    }

    public function testProjectConfigurationShowsNoSiteLevelReminder(): void
    {
        $this->module->setSystemSetting('system-cache-refresh-pending', json_encode(['site-cat']));
        $original = [['key' => 'project-category-list', 'name' => 'List of Ontologies for the project']];

        $this->assertSame($original, $this->module->redcap_module_configuration_settings('42', $original));
    }

    /**
     * Before the split the site list was the system row under
     * 'cache-refresh-pending'. A project read moves it to the site key first,
     * so it isn't read through the fallback, and the old row is removed.
     */
    public function testLegacySiteRowMovesToSiteKeyBeforeProjectRead(): void
    {
        $this->module->setSystemSetting('cache-refresh-pending', json_encode(['site-cat']));

        $this->assertSame([], $this->module->getCacheRefreshPending('42'));
        $this->assertArrayNotHasKey('cache-refresh-pending', $this->module->systemSettings);
        $this->assertSame(json_encode(['site-cat']), $this->module->systemSettings['system-cache-refresh-pending']);
        $this->assertSame(['site-cat'], $this->module->getCacheRefreshPending(null));
    }

    public function testLegacySiteRowMergesIntoExistingSiteList(): void
    {
        $this->module->setSystemSetting('system-cache-refresh-pending', json_encode(['new-cat']));
        $this->module->setSystemSetting('cache-refresh-pending', json_encode(['old-cat', 'new-cat']));

        $this->assertSame(['new-cat', 'old-cat'], $this->module->getCacheRefreshPending(null));
        $this->assertArrayNotHasKey('cache-refresh-pending', $this->module->systemSettings);
    }

    /**
     * The first read after upgrading can come from the project refresh page,
     * a module page where a non-superuser may not write system settings.
     */
    public function testLegacySiteRowMigratesFromModulePageForNonSuperuser(): void
    {
        $this->module->systemSettings['cache-refresh-pending'] = json_encode(['site-cat']);
        $this->module->userBasedSettingPermissions = true;

        $this->assertSame([], $this->module->getCacheRefreshPending('42'));
        $this->assertSame(json_encode(['site-cat']), $this->module->systemSettings['system-cache-refresh-pending']);
        $this->assertArrayNotHasKey('cache-refresh-pending', $this->module->systemSettings);
    }

    /** Site names the old fallback copied into a project's row aren't the project's to refresh. */
    public function testProjectPendingOnlyListsTheProjectsOwnCategories(): void
    {
        $this->module->subSettings['project-category-list'] = [$this->projectCategory()];
        $this->module->setProjectSetting('cache-refresh-pending', json_encode(['site-cat', 'test-cat']), '42');

        $this->assertSame(['test-cat'], $this->module->getCacheRefreshPending('42'));
    }

    /** Project lists keep their key, so one saved before the split is still read. */
    public function testProjectPendingStillReadWhenSiteLevelPendingAlsoSet(): void
    {
        $this->module->subSettings['project-category-list'] = [$this->projectCategory()];
        $this->module->setSystemSetting('cache-refresh-pending', json_encode(['site-cat']));
        $this->module->setProjectSetting('cache-refresh-pending', json_encode(['test-cat']), '42');

        $this->assertSame(['test-cat'], $this->module->getCacheRefreshPending('42'));
        $this->assertSame(['site-cat'], $this->module->getCacheRefreshPending(null));
    }

    public function testConfigurationSettingsUnchangedWhenNothingPending(): void
    {
        $original = [['key' => 'project-category-list', 'name' => 'List of Ontologies for the project']];

        $settings = $this->module->redcap_module_configuration_settings('42', $original);

        $this->assertSame($original, $settings);
    }

    // --- System-level enable/disable (disable-cache-refresh) ---
    // A checkbox's one dependable default state is unchecked, and
    // config.json's own 'default' attribute for settings is documented as
    // unreliable - so the setting is phrased as an opt-out
    // ('disable-cache-refresh') specifically so "never set" means enabled.

    public function testCacheRefreshEnabledByDefaultWhenSettingNeverSet(): void
    {
        $this->module->subSettings['site-category-list'] = [$this->siteCategory()];
        \ExternalModules\ExternalModules::$isSuperUser = true;

        $response = $this->module->redcap_module_ajax('preview-cache-refresh', ['category' => 'test-cat'], null);

        $this->assertArrayNotHasKey('error', $response);
    }

    public function testLinkCheckDisplayHidesBothLinksWhenCacheRefreshDisabled(): void
    {
        $this->module->systemSettings['disable-cache-refresh'] = true;
        \ExternalModules\ExternalModules::$isSuperUser = true;
        \ExternalModules\ExternalModules::$moduleConfigurationUserRights = ['simple_ontology_provider' => true];

        $this->assertNull($this->module->redcap_module_link_check_display('42', ['key' => 'refresh-cache-project']));
        $this->assertNull($this->module->redcap_module_link_check_display(null, ['key' => 'refresh-cache-admin']));
    }

    public function testLinkCheckDisplayShowsBothLinksWhenCacheRefreshEnabled(): void
    {
        \ExternalModules\ExternalModules::$isSuperUser = true;
        \ExternalModules\ExternalModules::$moduleConfigurationUserRights = ['simple_ontology_provider' => true];

        $projectLink = ['key' => 'refresh-cache-project'];
        $adminLink = ['key' => 'refresh-cache-admin'];

        $this->assertSame($projectLink, $this->module->redcap_module_link_check_display('42', $projectLink));
        $this->assertSame($adminLink, $this->module->redcap_module_link_check_display(null, $adminLink));
    }

    public function testRedcapModuleAjaxRejectsBothActionsWhenCacheRefreshDisabled(): void
    {
        $this->module->systemSettings['disable-cache-refresh'] = true;
        $this->module->subSettings['project-category-list'] = [$this->projectCategory()];
        \ExternalModules\ExternalModules::$isSuperUser = true;
        \ExternalModules\AbstractExternalModule::$webServiceCache = [
            $this->cacheRow('42', 'test-cat', 'C1', 'Old Display One'),
        ];

        $previewResponse = $this->module->redcap_module_ajax('preview-cache-refresh', ['category' => 'test-cat'], '42');
        $applyResponse = $this->module->redcap_module_ajax('apply-cache-refresh', [
            'category' => 'test-cat',
            'entries' => [['project_id' => '42', 'value' => 'C1']],
        ], '42');

        $this->assertArrayHasKey('error', $previewResponse);
        $this->assertArrayHasKey('error', $applyResponse);
        // Confirms the reject happens before any cache mutation, not just before a permission grant.
        $this->assertSame('Old Display One', \ExternalModules\AbstractExternalModule::$webServiceCache[0]['label']);
    }

    public function testSaveConfigurationDoesNotFlagCategoryWhenCacheRefreshDisabled(): void
    {
        $this->module->subSettings['project-category-list'] = [$this->projectCategory()];
        $this->module->validateSettings($this->settingsPayload([], [
            'category' => ['test-cat'], 'name' => ['Test Category'], 'return-no-result' => [false],
            'values-type' => ['bar'], 'values' => ["C1|Display One\nC2|Display Two"],
        ]));

        $this->module->systemSettings['disable-cache-refresh'] = true;
        $this->module->subSettings['project-category-list'] = [$this->projectCategory([
            'project-values' => "C1|Display One Updated\nC2|Display Two",
        ])];

        $this->module->redcap_module_save_configuration('42');

        $this->assertSame([], $this->module->getCacheRefreshPending('42'));
    }

    public function testConfigurationSettingsDoesNotInjectBannerWhenCacheRefreshDisabledEvenWithPendingFlag(): void
    {
        $this->module->systemSettings['disable-cache-refresh'] = true;
        $this->module->setProjectSetting('cache-refresh-pending', json_encode(['test-cat']), '42');
        $original = [['key' => 'project-category-list', 'name' => 'List of Ontologies for the project']];

        $settings = $this->module->redcap_module_configuration_settings('42', $original);

        $this->assertSame($original, $settings);
    }

    // --- Adversarial-review fixes ---

    public function testSaveConfigurationDoesNotSpuriouslyFlagSystemCategoryWhenProjectSharesItsName(): void
    {
        // Regression coverage: categoriesBeforeSave used to be keyed only by
        // bare category name across a merged system+project list, so a
        // project shadowing a system category of the same name (the exact
        // override scenario this module supports elsewhere) collided under
        // one map key - the project's old value silently became the
        // baseline the *system* category's current value got compared
        // against too, spuriously flagging it as changed on every save.
        $this->module->currentProjectId = '42';
        $this->module->subSettings['site-category-list'] = [$this->siteCategory([
            'site-category' => 'shared', 'site-values' => 'sys-old',
        ])];
        $this->module->subSettings['project-category-list'] = [$this->projectCategory([
            'project-category' => 'shared', 'project-values' => 'proj-old',
        ])];

        $this->module->validateSettings($this->settingsPayload(
            ['category' => ['shared'], 'name' => ['Shared'], 'return-no-result' => [false], 'values-type' => ['bar'], 'values' => ['sys-old']],
            ['category' => ['shared'], 'name' => ['Shared'], 'return-no-result' => [false], 'values-type' => ['bar'], 'values' => ['proj-old']]
        ));

        // Nothing actually changes before redcap_module_save_configuration() runs.
        $this->module->redcap_module_save_configuration('42');

        $this->assertSame([], $this->module->getCacheRefreshPending('42'));
        $this->assertSame([], $this->module->getCacheRefreshPending(null));
    }

    public function testSaveConfigurationPrunesPendingCategoryThatNoLongerExists(): void
    {
        $this->module->subSettings['project-category-list'] = [$this->projectCategory()];
        $this->module->setProjectSetting('cache-refresh-pending', json_encode(['test-cat', 'renamed-away']), '42');

        $this->module->validateSettings($this->settingsPayload([], [
            'category' => ['test-cat'], 'name' => ['Test Category'], 'return-no-result' => [false],
            'values-type' => ['bar'], 'values' => ["C1|Display One\nC2|Display Two"],
        ]));
        // 'test-cat' is unchanged; 'renamed-away' no longer exists at all.

        $this->module->redcap_module_save_configuration('42');

        $this->assertSame(['test-cat'], $this->module->getCacheRefreshPending('42'));
    }

    public function testApplyCacheRefreshKeepsPendingFlagWhenSomeStaleEntriesNotConfirmed(): void
    {
        $this->module->subSettings['project-category-list'] = [$this->projectCategory([
            'project-values' => "C1|Display One\nC2|Display Two",
        ])];
        \ExternalModules\AbstractExternalModule::$webServiceCache = [
            $this->cacheRow('42', 'test-cat', 'C1', 'Old One'),
            $this->cacheRow('42', 'test-cat', 'C2', 'Old Two'),
        ];
        $this->module->setProjectSetting('cache-refresh-pending', json_encode(['test-cat']), '42');

        // Only C1 confirmed; C2 is still genuinely stale.
        $this->module->applyCacheRefresh('test-cat', '42', [
            ['project_id' => '42', 'value' => 'C1'],
        ]);

        $this->assertSame(['test-cat'], $this->module->getCacheRefreshPending('42'));
    }

    public function testApplyCacheRefreshClearsPendingFlagWhenAllStaleEntriesConfirmed(): void
    {
        $this->module->subSettings['project-category-list'] = [$this->projectCategory([
            'project-values' => "C1|Display One\nC2|Display Two",
        ])];
        \ExternalModules\AbstractExternalModule::$webServiceCache = [
            $this->cacheRow('42', 'test-cat', 'C1', 'Old One'),
            $this->cacheRow('42', 'test-cat', 'C2', 'Old Two'),
        ];
        $this->module->setProjectSetting('cache-refresh-pending', json_encode(['test-cat']), '42');

        $this->module->applyCacheRefresh('test-cat', '42', [
            ['project_id' => '42', 'value' => 'C1'],
            ['project_id' => '42', 'value' => 'C2'],
        ]);

        $this->assertSame([], $this->module->getCacheRefreshPending('42'));
    }

    public function testApplyCacheRefreshOnlyFetchesConfirmedValues(): void
    {
        // getCachedEntriesForValues() should be used at apply time rather
        // than fetching a project's whole cached category and filtering
        // client-side - an entry never confirmed and never stale-relevant
        // must not be touched or need to be fetched to be left alone.
        $this->module->subSettings['project-category-list'] = [$this->projectCategory()];
        \ExternalModules\AbstractExternalModule::$webServiceCache = [
            $this->cacheRow('42', 'test-cat', 'C1', 'Old Display One'),
            $this->cacheRow('42', 'test-cat', 'C2', 'Display Two'),
        ];

        $updated = $this->module->applyCacheRefresh('test-cat', '42', [
            ['project_id' => '42', 'value' => 'C1'],
        ]);

        $this->assertCount(1, $updated);
        $this->assertSame('C1', $updated[0]['value']);
        $this->assertSame('Display Two', \ExternalModules\AbstractExternalModule::$webServiceCache[1]['label']);
    }

    public function testRenderCacheRefreshWidgetListsCategoriesAndMarksPending(): void
    {
        $html = $this->module->renderCacheRefreshWidget('project', [
            ['category' => 'cat1', 'name' => 'Category One'],
            ['category' => 'cat2', 'name' => 'Category Two'],
        ], ['cat2']);

        $this->assertStringContainsString('data-scope="project"', $html);
        $this->assertStringContainsString("<option value='cat1'>Category One</option>", $html);
        $this->assertStringContainsString('values changed - refresh recommended', $html);
        $this->assertStringContainsString("value='cat2' selected", $html);
    }

    public function testRenderCacheRefreshWidgetShowsEmptyStateForSystemScope(): void
    {
        $html = $this->module->renderCacheRefreshWidget('system', [], []);

        $this->assertStringContainsString('No site-wide ontology categories are configured', $html);
    }

    public function testRenderCacheRefreshWidgetShowsEmptyStateForProjectScope(): void
    {
        $html = $this->module->renderCacheRefreshWidget('project', [], []);

        $this->assertStringContainsString('No project-level ontology categories are configured', $html);
    }
}
