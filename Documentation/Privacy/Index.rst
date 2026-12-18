..  _privacy:

=======
Privacy
=======

..  _privacy-data:

Which data leave your website?
==============================

Own sets
    Nothing. Rounds, answers and results stay in your database.

Qwissit sets
    Your web server sends to Qwissit (makewert, Germany):

    *   a pseudonym per person, made on your website from the frontend
        user or the random value of the guest cookie – no name, no
        e-mail address,
    *   the rounds played and the answers given, to put the questions
        together and score them,
    *   when connecting: the address of the site, the TYPO3 version and
        the version of the extension.

    The browser of the visitor does not connect to Qwissit: player,
    fonts, pictures and sounds come through your website.

Results are stored on your website (`tx_qwissit_result`). Guests get
the cookie `qwissit_guest` with a random value and its signature (one year, `HttpOnly`,
`SameSite=Lax`) so that their progress stays.

Terms and privacy policy of Qwissit are linked in the module
:guilabel:`Content > Qwissit > Settings`.

..  _privacy-person:

Data of a person
================

:guilabel:`Content > Qwissit > Data of a person` (administrators) lists
the frontend users with results on the sites of this TYPO3, newest
result first. The search field filters the list by user name, name or
e-mail address; it works in the browser, so nothing of it appears in an
address or a log. A click on a person shows the results. There you
export everything as JSON or delete it – on all sites of this TYPO3 and
at Qwissit, after a confirmation dialog. The frontend user itself stays.

A frontend user who started a round but finished none is not in the
list; open such a person with the uid of the frontend user in the field
below the list. Guests cannot be found: they are known only by a random
value in a cookie of their browser.

When a frontend user is deleted, this happens by itself (see
:ref:`deleting-users`).

:guilabel:`Disconnect` keeps the data of all learners of the site at
Qwissit for 30 days and deletes it then, or deletes it at once on
request (see :ref:`disconnect`). Persons deleted in the meantime wait
and are sent after the site connects again; after the 30 days at the
latest, everything is deleted.

..  _privacy-policy-text:

Text for your privacy policy
============================

The module shows this text at the end of :guilabel:`Content > Qwissit >
Settings`, in the language of the backend user. Adapt it to your website:

..  code-block:: text

    This website uses Qwissit (makewert, Germany) for learning quizzes.
    When you play a round, a pseudonym made on this website (no name, no
    e-mail address), the rounds and your answers are sent to Qwissit to
    put the questions together and score them. Your browser does not
    connect to Qwissit: everything runs through this website. Results
    are stored on this website. Guests get a cookie with a random value
    so that their progress stays. Legal basis: Art. 6(1)(b) GDPR for
    logged-in users, Art. 6(1)(f) GDPR for guests.

If you use own sets only, the part about Qwissit is not needed; keep
the sentences about the results and the guest cookie.
