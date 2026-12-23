# Plan: follow-ups on the content screen

Status: done on 2026-12-23. Lot 1 is released in the bundle 1.2.1 and the module 3.1.4 (#192); lots 2 (#195), 3 (#196)
and 4 (#197) come with the bundle 1.3.0. Written on `main` at 3c296155 (bundle 1.2.0, module 3.1.3).

## In short

Four changes asked by the maintainer after using the conversation (ADR 23) on a real site: say why nothing
can be written when the AI is not set up, fill in the fields of the template without leaving the screen,
answer the editor in the language of their back office, and make the input look like a part of the thread.

## 1. A draft nobody can write from the thread

**Seen.** On a shop with no AI connection, the "Writing" tab of a page says "This draft was not written from a
brief: a brief writes it again and starts a thread", with no button and no input. The editor is told of a
gesture that does not exist there, and does not see that sections can be changed by hand in the next tab.

**Cause.** In `_thread.html.twig` the sentence is printed whenever no brief opened the thread, while the "New
brief" button and the input also ask that the AI can serve the page (`cms_ai_available()`). The reason is
known (`AiAvailability::reason()`), but only the settings screen shows it.

**Change.**

- Without the AI, the thread says why (no connection or model, AI turned off, key unreadable...), in the words
  of the settings screen, with a link to the AI settings for whoever may open them. The sentence about the
  brief is printed only with its button.
- The same place says that sections are changed by hand in the "Sections" tab, with a button to it, and the
  screen opens on that tab.
- A profile without the right to generate gets the same way out, with its own reason.
- The reason goes through the availability port of the core, so that a Symfony host answers it too.

## 2. The fields of the template on the content screen

**Today.** The values are filled in on another screen: the "Fields" tab of the settings of the page. A
publication refused for an empty required field sends the editor there.

**Change.** A "Fields" panel on the content screen, for a page whose template has fields: same form, same
checks, saved by `CmsPageWriter::saveFields()`, which already writes the fields alone. The panel says that
the values are online once saved, which is the rule of a page; those of an item wait for its publication.
The refusal to publish opens it on the first empty required field. The tab of the settings screen stays. The
panel is then used for the items of the shop (`item-page-template.md`, lot 4).

## 3. The conversation in the language of the editor

**Today.** The prompt says "Write everything in it" of the language of the page, and asks for the reply without
naming a language. An editor with a French back office who edits the English version may be answered in
English.

**Change.** The content is written in the language being edited; everything said to the editor is in the
language of their back office. That covers the reply and the list of what was left out. The request carries
that language, read from the screen at the time of the call; a console command uses the default language of the
shop. The language in which the editor writes the message changes neither. Past replies are not translated.

## 4. An input that belongs to the thread

**Today.** The input is a plain text area at the foot of the panel, under a line, with its label hidden and the
file and the button below it. Nothing ties it to the messages above.

**Change.** One framed block that reads as the next message: the text, the file and the send button inside the
same frame, in the style of the messages of the editor, right under the last answer. A visible label names
what will be sent: the brief, a change of the page, or a change of the section aimed at. While a request runs,
the message sent shows in the thread and the input says that the answer is coming.

A mockup of the empty thread, the thread with messages and the section aimed at is approved by the maintainer
before any code.

## Lots

| Lot | Content | Days |
|---|---|---|
| 1 | The reason and the way out without the AI, on both hosts; then a corrective release of the bundle | 0.25 |
| 2 | The fields panel on the content screen of a page | 0.5 |
| 3 | The language of the conversation | 0.25 |
| 4 | The input: mockup, then the change and its check in a browser | 0.5 |
| 5 | Docs, back-office help, changelogs, release of the bundle and of the module | 0.25 |
| | Total | 1.75 |
| | Contingency | 0.25 |

Lot 1 comes first: it is the only one where the editor is stuck. Its release also carries the fix of
TheliaCMS 2.43.5 (#190), which waits for it (2026-12-23). The contingency covers a second round on the
mockup.

## Acceptance

- With no AI connection, the "Writing" tab names the reason, promises no brief, and leads to the sections.
- With the AI, the thread of a page never written from a brief offers "New brief" and the input, as today.
- A field changed in the panel is the one shown in the settings of the page, and the other way round.
- With a French back office, a request on the English version gives an English text and a French reply, whether
  the message was written in French or in English. Checked with real calls on two languages.
- The input is reached and sent with the keyboard, its label is read by a screen reader, and it stays usable at
  1440 pixels and on a narrow panel.
- Each new test seen red once; the shared behaviours are played on both hosts.

## Left out

- Hiding the "Writing" tab without the AI: the past exchanges stay readable there.
- A reply streamed as it is written (already left out by ADR 23).
