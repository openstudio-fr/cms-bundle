# Forms

A form is built on the forms screen, placed in a page as a section, and posted by visitors as HTML or as JSON. One rule handles both posts: [`FormSubmission::submit()`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Form/Front/FormSubmission.php). The answers are kept in `cms_form_submission`, mailed, and listed on the answers screen.

## Submission flow

The checks run in this order; the first that fails decides the answer:

1. The form exists. Otherwise 404.
2. The form is open. Otherwise "closed".
3. The trap field `website` is empty and the stamp `form_stamp` is plausible (signed for this form with `kernel.secret`, 3 seconds to 12 hours old). Otherwise the message is dropped in silence and the visitor is told it was sent: a robot learns nothing.
4. Each field is valid. Otherwise "rejected", with one message per field and what was typed.
5. No listener of `SubmissionCheckEvent` refuses it. Otherwise "refused", with the listener's message.
6. The sender is under the rate limit: `senderAttempts` kept messages per form and IP address in a window of `senderMinutes` ([Configuration](configuration.md#siteconfiguration)). Otherwise "throttled". Rejected and refused messages do not count.
7. The stamp has not carried a message yet. Otherwise dropped in silence.
8. The message is kept (if the form keeps its answers), `FormSubmitted` is dispatched, then the mails go out.

There is no CSRF token: the stamp and the trap replace it.

## Posting as HTML

The form drawn in a page posts to `POST /cms-form/{code}` (route `cms.form.submit`, [`CmsFormSubmitController`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Form/Front/CmsFormSubmitController.php)). The controller puts the outcome in a flash message and redirects (302) to the page the visitor came from, at the anchor of the form. The return address is taken from the `Referer` and kept on the host that served the request; anything else returns to `/`.

A page that holds a form is answered `private, no-store`: each display carries a stamp that is good for one message, so a shared copy would drop the next visitor's message.

!!! warning "Behind a CDN or a reverse proxy"
    The header wins over `http_cache_ttl`: with a lifetime of 600 seconds and a visitor with no session, a page without a form is `public, s-maxage=600` and the page that holds a form is `private, no-store`. So that page reaches your application on every request, and a cache that counts on `s-maxage` for the whole site has no hit on it. Do not make the proxy cache it with a rule of its own (a forced lifetime, `Cache-Control` rewritten): the next visitor would be given the stamp of the first, and the stamp is spent by the first message (step 7 above). The `html` of the [read API](read-api.md) page answer carries the stamp too; no test says what its `Cache-Control` is for a page that holds a form, so keep that answer out of a shared cache until you have read the header on your own site. Held by [`demo/tests/Front/FormSubmitTest::testAPageHoldingAFormIsNeverSharedWhateverTheCacheLifetimeAndAPageWithoutOneIs`](https://github.com/openstudio-fr/cms-bundle/blob/main/demo/tests/Front/FormSubmitTest.php).

## Posting as JSON

`POST /api/cms/forms/{code}` runs the same rule and answers 201, 422, 429, 410, 404 or 400. See [Read API](read-api.md#post-apicmsformscode).

## Mails

Two mails may follow a kept message ([`SubmissionMailer`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Form/SubmissionMailer.php)):

- To the recipients of the form: every answer in an HTML table and as text, `Reply-To` set to the first email answer, and a link to the answer on the answers screen when the form keeps its answers. Sent even when the form keeps nothing.
- A copy to the visitor, when the form asks for one and an email was given: the site's own text, no answers. At most 3 copies per address per day.

The sender is `senderAddress`, named `siteName` ([Configuration](configuration.md#siteconfiguration)).

On Symfony the mails go through [`SymfonyMailDelivery`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/Form/SymfonyMailDelivery.php):

| Your application | What happens |
|---|---|
| Has `symfony/mailer` and a transport | Each mail is sent through `MailerInterface` |
| Has no `symfony/mailer` | Each mail is skipped, and a `warning` is logged for each one: "a form mail was not sent, this application has no mailer" |
| Has a mailer that throws | The error is logged at `error` level. The message stays kept and the visitor is told it was sent |

The texts of the mails are translated in the `openstudio_cms` domain, the one of every text of the bundle: Symfony reads its catalogues `translations/openstudio_cms.{en_US,fr_FR,de_DE}.php` from the bundle by itself. To change a text or add a language, put `translations/openstudio_cms.<locale>.php` (or `.yaml`, `.xlf`) in your application: it comes before the bundle's.

## Events

### `SubmissionCheckEvent`

[`OpenStudio\CmsBundle\Form\SubmissionCheckEvent`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Form/SubmissionCheckEvent.php) is dispatched once a message is valid, before the rate limit. It carries `formCode` and `request`. Call `refuse($message)` to turn the message down: propagation stops, the visitor sees your message above the form and keeps what was typed.

```php
use OpenStudio\CmsBundle\Form\SubmissionCheckEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
final readonly class CaptchaCheck
{
    public function __invoke(SubmissionCheckEvent $event): void
    {
        if ('' === (string) $event->request->request->get('captcha_token')) {
            $event->refuse('Please confirm you are not a robot.');
        }
    }
}
```

### `FormSubmitted`

[`OpenStudio\CmsBundle\Form\FormSubmitted`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Form/FormSubmitted.php) is dispatched by [`EventSubmissionAnnouncer`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/Form/EventSubmissionAnnouncer.php) when an answer has been kept, before the mails. It carries `formCode`, `submissionId` and `locale`. A form that keeps no answers dispatches nothing.

A listener cannot change the outcome. If it throws, the error is logged at `error` level, the answer stays kept, and the visitor is told the message was sent.

```php
use OpenStudio\CmsBundle\Form\FormSubmitted;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
final readonly class PushToCrm
{
    public function __invoke(FormSubmitted $submitted): void
    {
        // $submitted->formCode, $submitted->submissionId, $submitted->locale
    }
}
```

## Answers screen

The answers of a form are listed on `/admin/cms/forms/{id}/submissions`, with filters, a summary, export to CSV or JSON, status changes and deletion. See [Back-office screens](back-office.md#forms-and-answers).

## Purging

The throttle counters and the answers past their retention are purged by `php bin/console openstudio_cms:maintenance:purge` (`--dry-run` to list without deleting). Run it once a day from a cron line or the Symfony Scheduler.
