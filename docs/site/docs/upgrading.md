# Upgrading

Changes that ask something of an integrator, newest first. There is no release of the bundle yet: entries go under "Unreleased" and are grouped by release from the first tagged pre-release (step 8).

This page is not the changelog of the Thelia module (`CHANGELOG.md`), which describes TheliaCMS releases for Thelia shops.

## How an entry is written

- One entry per change you must act on: a route, a parameter, a port, a Twig function, a payload, a required package, a renamed class or service tag.
- Start with what to do, then what changed. Name things as the code does.
- Link the page of this site that describes the new state.
- Added in the same pull request as the change.

Example:

```markdown
- Set the new parameter `openstudio_cms.example_directory` if your files are not under the media
  directory. The default is `{media_directory}/example`. See [Configuration](configuration.md).
```

## Unreleased

- **A Thelia module or a host that names a class of the generator of pages or components**: `PageGenerator`, `PromptBuilder`, `DocumentChecker`, `ComponentGenerator`, `ComponentPrompt`, `ComponentResult`, `SampleRecords` and `MakeComponentTool` moved from `TheliaCMS\` to `OpenStudio\CmsBundle\`, under the same sub-namespace. Change the `use` lines. `DocumentChecker` now takes a `Theme\FrontTheme`, `SampleRecords` a `Generation\Component\CatalogueSamples`; the declarations of the usages stay on Thelia (`PageGeneratorUsage`, `ComponentGeneratorUsage`). A host that implements `FrontTheme` adds `servesView()`. See [Extending](extending.md#replacing-a-port).
- **A host that runs a Symfony application with the AI**: a file joined to a brief or to a component is now judged before the call (one call on the `fast` range for each slice of 20 000 characters), and the call refused when the file instructs or the judge gives no verdict. Give the `fast` range a model, or set `reference_file_judge: off` in `openstudio_cms.ai` to send files unjudged. See [AI on a Symfony host](ai.md#the-file-joined-to-a-brief-is-judged).
- **A Thelia module or a host that names a class of the generator**: `GenerationRunner`, `GenerationLog`, `GenerationResult`, `Usage`, `ShopContext`, `PromptPurger`, `GatewayFailures`, `ObservedStream`, `SentBackAnswer`, `StreamCutException`, `GeneratorToolDefinitions`, `GeneratorTools`, `GeneratorToolInterface`, the tools `SearchPagesTool`, `SearchFormsTool`, `SearchMediaTool`, `ReadSectionTool`, `ReadSkillTool`, `ImportImageTool`, `ReadUrlTool`, `TextGenerator`, `TextPrompt`, `TextRequest`, `TextResult` and `ProvenanceMark` moved from `TheliaCMS\` to `OpenStudio\CmsBundle\`, under the same sub-namespace. Change the `use` lines. `GatewayFailures` now takes a `CallCosts`, `ReadUrlTool` a `Generation\Tool\PublicWebClient`, `PromptPurger` the ledger and a `KeptPrompts`; the services of the container are wired already. See [Extending](extending.md#replacing-a-port).
- **A host that replaces `GenerationLedger`**: implement `keptPrompts()` and `emptyPrompts()`, played by `Generation/GenerationLedgerContract`. See [Extending](extending.md#replacing-a-port).
- **A host that runs a Symfony application**: run `doctrine:migrations:diff` and `migrate`: the bundle adds the table `cms_ai_usage_log` (the usage log of the AI), 36 tables in all. To have the AI gateway, install `symfony/ai-platform` and the bridge of your provider, declare the platform as a service and pass `ai: AiConfiguration::fromArray([...])` to `SymfonyServices::configure()`; without it nothing changes. Schedule `openstudio_cms:maintenance:purge` if you want the prompts of the log emptied after `prompt_retention_days`. See [AI on a Symfony host](ai.md).
- **A host whose firewall closes every path**: leave `/cms-component-preview/` open, and let the firewall read the session on it (a POST needs a signed-in administrator). Set `framework.secret`. See [Configuration](configuration.md#signed-preview-of-a-component).
- **A host that replaces the `@CmsAdmin` layout**: the screens of the components open their "add to the page" dialog as a Bootstrap modal; load Bootstrap's modal script, or the default layout's `cms-admin.js` (it also switches the tabs of the settings of a page: load Bootstrap's tab script too). See [Back-office screens](back-office.md#screens-served-on-symfony).
- **A host that links to the component screens**: `admin.cms.components.*` is served on Symfony, and the Symfony navigation shows "Components". `admin.cms.components.add_to_page` reads the language as a locale (`language=fr_FR`) where it read a language identifier; a post with an identifier is refused. See [Back-office screens](back-office.md#screens-served-on-symfony).
- **A host that declares a `ContentKind`**: `backUrl()` now takes the locale being edited (`string $locale`) where it took a language identifier (`int $languageId`). Change the signature, and write the language into your link with `EditedLocale::PARAMETER` instead of an identifier. See [Extending](extending.md#a-kind-of-content).
- **A host that replaces a port**: `Generation\GeneratorAvailability` and `Component\Admin\ToolkitAddresses` are new, with null implementations aliased by `SymfonyServices` (no generator, no toolkit). A host that serves the screens of the content editor from its own services provides them. See [Extending](extending.md).
- **A host that serves the content editor from its own services**: `Generation\Admin\ContentTargetResolver` is now an interface of the core (it was the Thelia adapter's), and `ContentScreenTarget::language()` returns a `Language` where `lang()` returned the language of the host; the screen no longer carries a language identifier. `Catalogue\Storage\ItemRevisionRows` has a null implementation aliased by `SymfonyServices`. See [Extending](extending.md).
- **A host that replaces the `@CmsAdmin` layout**: the form theme of the section forms of the content editor is `@CmsAdmin/_form_theme_base.html.twig` (`bootstrap_5_layout.html.twig` by default); provide it to draw them with your own. The links and forms of the editor carry `edit_locale`; the former `edit_language_id` is still read. See [Back-office screens](back-office.md#layout).
- **A host that links to the content editor of a page**: `admin.cms.pages.content.edit` is served on Symfony (`/admin/cms/pages/{id}/content`). See [Back-office screens](back-office.md#screens-served-on-symfony).
- **A host that serves a site under a sub-folder and gives no `siteUrl`**: nothing to do, the links built from the request now carry the base path; set `siteUrl` (with the folder) to make it explicit. See [Site under a sub-folder](back-office.md#site-under-a-sub-folder).
- **A host that replaces the `@CmsAdmin` layout**: also provide `_pagination.html.twig`, `_editor_scripts.html.twig`, `_hook_cards.html.twig` and `_language_flag.html.twig` if you want more than the defaults of the bundle (the page and menu screens include them). See [Back-office screens](back-office.md#layout).
- **A host that replaces a port**: `Notice\NativeContentBanner` and `Media\Admin\ImageUploads` are new, with null implementations aliased by `SymfonyServices`. See [Extending](extending.md).
