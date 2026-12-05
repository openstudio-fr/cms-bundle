<?php

declare(strict_types=1);

/*
 * This file is part of the Thelia package.
 * http://www.thelia.net
 *
 * (c) OpenStudio <info@thelia.net>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace OpenStudio\CmsBundle\Tests\Contract\Admin;

use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Skill\Storage\SkillRows;
use OpenStudio\CmsBundle\Skill\Storage\SkillValues;
use OpenStudio\CmsBundle\Skill\Storage\StoredSkill;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;

/**
 * The skills screen, requested over HTTP through the whole kernel: the shipped skills, an edit saved, the shipped text put
 * back, the arrows, and what a profile that may only look is refused.
 */
trait SkillScreenContract
{
    private const string SKILLS = '/admin/cms/skills';

    /** A skill the module ships. */
    private const string SKILL = 'seo';

    abstract protected function openScreen(string $url): Crawler;

    /**
     * @param array<string, mixed>  $parameters
     * @param array<string, string> $server
     */
    abstract protected function sendRequest(string $method, string $url, array $parameters = [], array $server = []): int;

    abstract protected function lastScreen(): Crawler;

    abstract protected function followTheRedirect(): Crawler;

    abstract protected function signInWithAccess(string $resource, AccessLevel $access): void;

    abstract protected function skillRows(): SkillRows;

    /** Sows the shipped skills, as the first read does. */
    abstract protected function sowSkills(): void;

    public function testTheScreenListsTheShippedSkills(): void
    {
        $list = $this->openScreen(self::SKILLS);

        foreach (['accessibility', 'catalogue', 'copywriting', 'design-system', 'page-structure', self::SKILL, 'translation'] as $code) {
            self::assertSame(1, $list->filterXPath(\sprintf('//*[@data-testid="cms-skill-row-%s"]', $code))->count(), $code.' is listed.');
            self::assertSame(0, $list->filterXPath(\sprintf('//*[@data-testid="cms-skill-edited-%s"]', $code))->count(), $code.' is as shipped.');
        }

        self::assertSame('1', $list->filterXPath(\sprintf('//*[@data-testid="cms-skill-enabled-%s"]', self::SKILL))->attr('data-enabled'));
    }

    public function testEditingASkillSavesItsTextAndWhetherItIsRead(): void
    {
        $form = $this->editForm();
        $form['cms_skill[body]'] = 'Write the title under sixty characters.';
        $enabled = $form['cms_skill[enabled]'];
        \assert($enabled instanceof ChoiceFormField);
        $enabled->untick();
        $form['cms_skill[position]'] = '4';

        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));

        $saved = $this->stored();
        self::assertSame('Write the title under sixty characters.', $saved->body);
        self::assertFalse($saved->enabled);
        self::assertSame(4, $saved->position);
        $list = $this->followTheRedirect();
        self::assertSame(1, $list->filterXPath(\sprintf('//*[@data-testid="cms-skill-edited-%s"]', self::SKILL))->count(), 'The list marks the skill as edited.');
        self::assertSame('0', $list->filterXPath(\sprintf('//*[@data-testid="cms-skill-enabled-%s"]', self::SKILL))->attr('data-enabled'));
        self::assertGreaterThan(0, $list->filterXPath('//*[@role="alert"]')->count());
    }

    public function testABlankTextIsRefusedByTheConstraintsOfTheForm(): void
    {
        $this->openScreen(self::SKILLS);
        $before = $this->stored()->body;
        $form = $this->editForm();
        $form['cms_skill[body]'] = '   ';

        self::assertSame(200, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));

        self::assertGreaterThan(0, $this->lastScreen()->filterXPath('//*[contains(concat(" ", normalize-space(@class), " "), " invalid-feedback ") or contains(concat(" ", normalize-space(@class), " "), " form-error-message ")]')->count());
        self::assertSame($before, $this->stored()->body);
    }

    public function testRestoringASkillPutsTheShippedTextBack(): void
    {
        $this->openScreen(self::SKILLS);
        $shipped = $this->stored()->body;
        $form = $this->editForm();
        $form['cms_skill[body]'] = 'Rewritten by the site.';
        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));
        self::assertSame('Rewritten by the site.', $this->stored()->body);

        $action = self::SKILLS.'/'.self::SKILL.'/restore';
        $screen = $this->openScreen(self::SKILLS.'/'.self::SKILL);
        $token = (string) $screen->filterXPath(\sprintf('//form[@action="%s"]//input[@name="_token"]', $action))->attr('value');

        self::assertSame(302, $this->sendRequest('POST', $action, ['_token' => $token]));

        self::assertSame($shipped, $this->stored()->body);
        self::assertSame(0, $this->followTheRedirect()->filterXPath(\sprintf('//*[@data-testid="cms-skill-edited-%s"]', self::SKILL))->count());
    }

    public function testTheArrowsOfTheListMoveASkillOneSlot(): void
    {
        $screen = $this->openScreen(self::SKILLS);
        $codes = $this->codesOf($screen);
        $offset = array_search(self::SKILL, $codes, true);
        self::assertIsInt($offset);
        self::assertGreaterThan(0, $offset);

        $action = self::SKILLS.'/'.self::SKILL.'/move/up';
        $token = (string) $screen->filterXPath(\sprintf('//form[@action="%s"]//input[@name="_token"]', $action))->attr('value');

        self::assertSame(302, $this->sendRequest('POST', $action, ['_token' => $token]));

        [$codes[$offset - 1], $codes[$offset]] = [$codes[$offset], $codes[$offset - 1]];
        self::assertSame($codes, $this->codesOf($this->followTheRedirect()), 'The skill took the place of the one above it.');
        self::assertSame($offset, $this->stored()->position);
    }

    public function testSeeingTheSkillsIsNotTheRightToChangeThem(): void
    {
        $this->openScreen(self::SKILLS);
        $before = $this->stored();
        $this->signInWithAccess('admin.cms.settings', AccessLevel::View);

        $list = $this->openScreen(self::SKILLS);
        self::assertGreaterThan(0, $list->filterXPath('//*[starts-with(@data-testid, "cms-skill-row-")]')->count(), 'The list is readable.');
        self::assertSame(0, $list->filterXPath('//*[starts-with(@data-testid, "cms-skill-up-")]')->count(), 'No arrow to reorder is offered.');
        $token = (string) $list->filterXPath('//meta[@name="bo-token"]')->attr('content');
        $server = ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_SEC_FETCH_SITE' => 'same-origin', 'HTTP_X_CSRF_TOKEN' => $token];

        $edit = $this->editForm();
        $values = $edit->getPhpValues();
        $values['cms_skill']['body'] = 'Rewritten without the right to.';
        self::assertSame(403, $this->sendRequest('POST', $edit->getUri(), $values));
        self::assertSame(403, $this->sendRequest('POST', self::SKILLS.'/'.self::SKILL.'/restore', [], $server));
        self::assertSame(403, $this->sendRequest('POST', self::SKILLS.'/'.self::SKILL.'/move/up', [], $server));
        self::assertSame($before->body, $this->stored()->body);
        self::assertSame($before->position, $this->stored()->position);
    }

    public function testASkillTheSiteWroteHasNoShippedTextToPutBack(): void
    {
        $this->openScreen(self::SKILLS);
        $this->skillRows()->add(new SkillValues('own-skill', 'Own skill', null, 'Written here.', null, 'site', 99, true, false));
        $screen = $this->openScreen(self::SKILLS.'/own-skill');
        $token = (string) $screen->filterXPath('//meta[@name="bo-token"]')->attr('content');

        self::assertSame(404, $this->sendRequest('POST', self::SKILLS.'/own-skill/restore', [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_SEC_FETCH_SITE' => 'same-origin', 'HTTP_X_CSRF_TOKEN' => $token]));
        self::assertSame('Written here.', $this->skillRows()->find('own-skill')?->body);
    }

    public function testACodeNobodyShippedAnswers404(): void
    {
        self::assertSame(404, $this->sendRequest('GET', self::SKILLS.'/nope'));
    }

    private function editForm(): \Symfony\Component\DomCrawler\Form
    {
        return $this->openScreen(self::SKILLS.'/'.self::SKILL)->filterXPath('//form[@name="cms_skill"]')->form();
    }

    private function stored(): StoredSkill
    {
        $this->sowSkills();
        $skill = $this->skillRows()->find(self::SKILL);
        self::assertNotNull($skill, self::SKILL.' is sown.');

        return $skill;
    }

    /** @return list<string> */
    private function codesOf(Crawler $screen): array
    {
        return $screen->filterXPath('//*[starts-with(@data-testid, "cms-skill-row-")]')->each(static fn (Crawler $row): string => substr((string) $row->attr('data-testid'), \strlen('cms-skill-row-')));
    }
}
