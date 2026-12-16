@extends('layouts.article', [
    'metaTitle' => 'Privacy Policy - Overlabels',
    'metaDescription' => 'Overlabels Privacy Policy - Learn how we collect, use, and protect your data.',
    'canonical' => url('/privacy'),
])

@php
    $table = 'w-full min-w-xl border-collapse text-left text-base';
    $head = 'border-b border-border';
    $row = 'border-b border-border/60';
@endphp

@section('content')
    <h1 class="mb-3 text-3xl leading-[1.1] font-bold tracking-tight sm:text-4xl">Privacy Policy</h1>
    <p class="text-base text-muted-foreground">Last updated: December 16, 2026</p>

    <h2>1. Introduction</h2>
    <p>
        Welcome to Overlabels ("we," "our," or "us"). We are committed to protecting your personal information and your right to privacy. This
        Privacy Policy explains how we collect, use, disclose, and safeguard your information when you use our service.
    </p>

    <h2>2. Information We Collect</h2>
    <h3>Information You Provide</h3>
    <ul>
        <li>
            Twitch account information (display name and Twitch user ID). We do not store your email address: it is stripped from the Twitch login
            response before anything is saved, and there is no column to hold it
        </li>
        <li>Overlay templates and configurations you create</li>
        <li>
            Lists you create through the dashboard or chat commands, including the values your viewers contribute (chatter display names, custom
            messages, etc.)
        </li>
        <li>Communication data when you contact our support</li>
        <li>Reports you submit about a publicly listed overlay (see "Reporting a public overlay" below)</li>
    </ul>

    <h3>Information Collected Automatically</h3>
    <ul>
        <li>
            Your IP address and browser user agent, recorded against your login sessions and against each use of an overlay access token. Overlay
            access logs are deleted after 90 days
        </li>
        <li>Events Twitch sends us about your channel, which are deleted after 90 days</li>
    </ul>
    <p>
        We use one analytics tool: Cloudflare Web Analytics, on this site and on the pages that serve your overlays. It counts page views and
        measures how fast pages load. It sets no cookies, stores nothing in your browser and does not build a profile of you. It only reports
        the address of a page without anything after a "#" or "?", so your overlay access token never reaches it. There is no Google Analytics,
        no Plausible, no Fathom, no PostHog, no Mixpanel, no Hotjar, no Matomo and no advertising pixel, and we do not use tracking cookies. The
        only cookie we set is the one that keeps you logged in. We do not geolocate your IP address or send it to any third party.
    </p>
    <p>
        New accounts help us improve the first few minutes on Overlabels. For your first 48 hours, or until you install your first
        product (whichever comes first), we note which dashboard pages you open, what you click and how long you stay. That shows us
        where new streamers get stuck. We never record what you type or where your mouse goes, and your overlays are never part of it.
        It stays on our own server and is shared with no one. Click details are deleted after 90 days, and a short summary after a year.
        If you delete your account, that summary stays, but nothing in it says it was yours.
    </p>
    <p>
        For a complete, plain-language inventory of every table and how long each thing is kept, see
        <a href="/help/your-data">Your data on Overlabels</a>.
    </p>

    <h3>Information from Twitch</h3>
    <ul>
        <li>Stream data (follower count, subscriber count, viewer statistics)</li>
        <li>Channel information and settings</li>
        <li>EventSub notifications (follows, raids, subscriptions)</li>
    </ul>

    <h3>Duck Designer and Duck'n Quack ducks (viewers)</h3>
    <p>
        Viewers can design and own their own duck without being a streamer on Overlabels. For them we keep:
    </p>
    <ul>
        <li>
            Your Twitch account id, display name and profile picture, from logging in with Twitch. The Duck Designer login asks Twitch for no
            permissions, and we never store your email address.
        </li>
        <li>The ducks you save (up to ten) and which one swims when you type <code>!duck</code>.</li>
        <li>
            While you get a duck ready to own: the numbers you pick, the number held for you (for one hour), and the sheen and border color you
            chose.
        </li>
        <li>
            When you own a duck in the Duck'n Quack by Overlabels panel on Twitch: the Bits record Twitch sends us, which is the transaction id, your
            Twitch account id, the channel you used the Bits in, the product and its amount in Bits, and which duck you got. Twitch handles
            the payment; we never see how you got your Bits.
        </li>
    </ul>
    <p>
        The panel only knows who you are if you choose to share your Twitch identity with it. Without that you can design ducks in it, but it
        cannot keep them, and it stores nothing about you.
    </p>
    <p>
        When you share it, Twitch gives us your Twitch account id, and we use it to keep and find your ducks. If you have never logged in to
        Overlabels, the first duck you save in the panel creates a viewer account for that id, with your Twitch display name and profile
        picture, and keeps exactly what is listed above. If you log in at Overlabels later, the ducks you made in the panel are already there.
    </p>

    <h2>3. How We Use Your Information</h2>
    <p>We use your information to:</p>
    <ul>
        <li>Provide and maintain our overlay services</li>
        <li>Process and display real-time stream events</li>
        <li>Save and manage your overlay templates</li>
        <li>Communicate with you about service updates</li>
        <li>Improve our services and develop new features</li>
        <li>Ensure security and prevent fraud</li>
        <li>Comply with legal obligations</li>
    </ul>

    <h2>4. Data Sharing and Disclosure</h2>
    <p>
        We do not sell your personal information. These are all the companies that receive data when you use Overlabels, what they receive, and
        why. Where a company is outside the EU, see International Data Transfers below.
    </p>

    <h3>Services that run Overlabels</h3>
    <div class="mb-6 overflow-x-auto">
        <table class="{{ $table }}">
            <thead>
                <tr class="{{ $head }}">
                    <th class="py-2 pr-4 font-semibold">Service</th>
                    <th class="py-2 pr-4 font-semibold">What it receives</th>
                    <th class="py-2 pr-4 font-semibold">Why</th>
                    <th class="py-2 font-semibold">Where</th>
                </tr>
            </thead>
            <tbody class="align-top">
                <tr class="{{ $row }}">
                    <td class="py-2 pr-4">Linode (Akamai)</td>
                    <td class="py-2 pr-4">Everything Overlabels stores</td>
                    <td class="py-2 pr-4">Our servers and database</td>
                    <td class="py-2">Frankfurt, Germany</td>
                </tr>
                <tr class="{{ $row }}">
                    <td class="py-2 pr-4">Cloudflare</td>
                    <td class="py-2 pr-4">
                        All traffic to our websites, uploaded images, the page analytics described above, and the events Twitch sends us about your
                        channel, held in a queue until our servers pick them up (normally a second or two, at most four days if our servers are down)
                    </td>
                    <td class="py-2 pr-4">Network, security, image storage, analytics</td>
                    <td class="py-2">Images in the EU. Network and event queue worldwide</td>
                </tr>
                <tr class="{{ $row }}">
                    <td class="py-2 pr-4">Scaleway</td>
                    <td class="py-2 pr-4">Database backups</td>
                    <td class="py-2 pr-4">A second backup copy</td>
                    <td class="py-2">Paris, France</td>
                </tr>
                <tr class="{{ $row }}">
                    <td class="py-2 pr-4">Twitch</td>
                    <td class="py-2 pr-4">
                        Your login, the requests Overlabels makes for your channel, and the Duck'n Quack panel's requests and Bits transactions
                    </td>
                    <td class="py-2 pr-4">Overlabels is built on Twitch</td>
                    <td class="py-2">United States</td>
                </tr>
                <tr class="{{ $row }}">
                    <td class="py-2 pr-4">Bunny Fonts</td>
                    <td class="py-2 pr-4">Your IP address, when a page loads its font</td>
                    <td class="py-2 pr-4">The font our website uses</td>
                    <td class="py-2">EU</td>
                </tr>
                <tr>
                    <td class="py-2 pr-4">Healthchecks.io</td>
                    <td class="py-2 pr-4">No personal data, only a signal that the daily backup ran</td>
                    <td class="py-2 pr-4">Warns us when a backup fails</td>
                    <td class="py-2">EU</td>
                </tr>
            </tbody>
        </table>
    </div>

    <h3>Services used only when you use a feature</h3>
    <div class="mb-6 overflow-x-auto">
        <table class="{{ $table }}">
            <thead>
                <tr class="{{ $head }}">
                    <th class="py-2 pr-4 font-semibold">Service</th>
                    <th class="py-2 pr-4 font-semibold">What it receives</th>
                    <th class="py-2 pr-4 font-semibold">When</th>
                    <th class="py-2 font-semibold">Where</th>
                </tr>
            </thead>
            <tbody class="align-top">
                <tr class="{{ $row }}">
                    <td class="py-2 pr-4">Ko-fi, Streamlabs, Fourthwall, Buy Me a Coffee, Throne</td>
                    <td class="py-2 pr-4">The connection details, and the events the service sends us</td>
                    <td class="py-2 pr-4">Only the services you connect</td>
                    <td class="py-2">Differs per service</td>
                </tr>
                <tr class="{{ $row }}">
                    <td class="py-2 pr-4">ElevenLabs</td>
                    <td class="py-2 pr-4">Only the text of an alert you set up to be spoken</td>
                    <td class="py-2 pr-4">Text-to-speech alerts</td>
                    <td class="py-2">United States</td>
                </tr>
                <tr class="{{ $row }}">
                    <td class="py-2 pr-4">Freesound</td>
                    <td class="py-2 pr-4">Only your search terms</td>
                    <td class="py-2 pr-4">Searching the sound library</td>
                    <td class="py-2">Spain</td>
                </tr>
                <tr>
                    <td class="py-2 pr-4">Discord</td>
                    <td class="py-2 pr-4">Your Twitch name and ID and what you wrote, when you suggest an integration</td>
                    <td class="py-2 pr-4">The suggestion form. Backup alerts go there too, with no personal data</td>
                    <td class="py-2">United States</td>
                </tr>
            </tbody>
        </table>
    </div>

    <h3>Services your browser or OBS contacts directly</h3>
    <p>
        Some content is loaded by the browser showing it, not by our servers. These services see the IP address of that browser, which for an
        overlay is the computer running OBS.
    </p>
    <div class="mb-5 overflow-x-auto">
        <table class="{{ $table }}">
            <thead>
                <tr class="{{ $head }}">
                    <th class="py-2 pr-4 font-semibold">Service</th>
                    <th class="py-2 pr-4 font-semibold">What it receives</th>
                    <th class="py-2 font-semibold">When</th>
                </tr>
            </thead>
            <tbody class="align-top">
                <tr class="{{ $row }}">
                    <td class="py-2 pr-4">Twitch</td>
                    <td class="py-2 pr-4">IP address, and which channel's chat is read</td>
                    <td class="py-2">Overlays that show chat read it straight from Twitch</td>
                </tr>
                <tr class="{{ $row }}">
                    <td class="py-2 pr-4">BetterTTV, FrankerFaceZ, 7TV</td>
                    <td class="py-2 pr-4">IP address, and which channel's emotes are loaded</td>
                    <td class="py-2">Overlays that show chat emotes</td>
                </tr>
                <tr>
                    <td class="py-2 pr-4">OpenStreetMap</td>
                    <td class="py-2 pr-4">IP address, and which part of the map is shown</td>
                    <td class="py-2">GPS maps</td>
                </tr>
            </tbody>
        </table>
    </div>
    <p>
        Anything you add to your own overlays yourself, such as fonts or images from another website, is loaded from wherever you point it.
    </p>

    <p>Beyond these services, we only share your data:</p>
    <ul>
        <li><strong>Legal Requirements:</strong> When required by law or to protect our rights</li>
        <li><strong>Business Transfers:</strong> In connection with a merger, sale, or acquisition</li>
        <li><strong>Your Consent:</strong> With your explicit permission</li>
    </ul>

    <h3>An owned duck is public</h3>
    <p>
        An owned duck has its own card page, <code>overlabels.com/ducks/owned/&lt;number&gt;</code>, also at
        <code>ducks.cards/&lt;number&gt;</code>. Anyone with the link can see the duck, its number, its sheen, the Twitch display name of
        whoever owns it and the date they got it, and the picture that shows when the link is shared. The page asks search engines not to list
        it. In a channel that plays Duck'n Quack, anyone in chat can link an owned duck's card with <code>!showduck &lt;number&gt;</code>, and
        when you own a duck the Overlabels bot may say so in that channel's chat.
    </p>
    <p>
        Your duck's design is sent to every Duck'n Quack pond your duck swims in, which is on stream and public anyway.
    </p>

    <h3>Who at Overlabels can see your content</h3>
    <p>
        Overlabels administrators can see the contents of your account, whether you made something private or not. That includes the source
        code, screenshots and controls of your overlays and alerts, your kits, your Lists, your bot commands, the events on your account, the
        names and access logs of your overlay access tokens (including IP addresses), and your login sessions. Making an overlay or kit private
        hides it from other users and from the public. It does not hide it from administrators.
    </p>
    <p>
        Administrators can also open your Overlabels account as if they were you (we call this impersonation). While they do, they see and can
        do everything you can do in Overlabels, including editing your overlays and using the Twitch permissions you gave Overlabels when you
        connected your channel. Almost all of those permissions only read data. The one that changes anything lets Overlabels edit your
        channel's stream information, such as its title and category. This does not give them access to your Twitch account itself: they never
        see your Twitch password, they can't log in to Twitch as you, and they can't do anything on Twitch beyond what you authorized Overlabels
        to do. Starting and stopping impersonation is recorded in an audit log with the administrator's identity and IP address. They cannot see
        your overlay access tokens themselves: we only store a fingerprint of each token, not the token.
    </p>
    <p>
        <strong>Our promise: we stay out of your overlays.</strong> Being able to edit your account is not the same as being allowed to.
        Administrators never add to or change what you host on Overlabels unless you explicitly ask us to. You can ask in a Discord
        conversation, by email or in a GitHub issue. The only time we change or remove your content, or remove your account, without being asked
        is when something you host on Overlabels breaks our
        <a href="/terms">Terms of Service</a>. This is a promise, not a technical
        limit. What you show on your Twitch stream remains your own responsibility.
    </p>
    <p>
        We look at your content to answer your support requests, to investigate reports and abuse, and to keep the service working. The
        administrator role is held by the people who run Overlabels, and is given to as few accounts as possible. More detail is on
        <a href="/help/your-data">Your data on Overlabels</a>.
    </p>

    <h2>5. Data Security</h2>
    <p>
        We implement appropriate technical and organizational measures to protect your personal information, including:
    </p>
    <ul>
        <li>TLS in transit, and encryption at rest for every credential we hold: your Twitch tokens and every integration credential</li>
        <li>Regular security audits and updates</li>
        <li>Access controls and authentication</li>
        <li>Secure API token management</li>
    </ul>

    <h2>6. Data Retention</h2>
    <p>
        We retain your personal information for as long as necessary to provide our services and fulfill the purposes outlined in this policy.
        When you delete your account, we will delete or anonymize your personal information within 30 days, except where we are required to
        retain it by law.
    </p>
    <h3>Lists and snapshots</h3>
    <p>
        You can create Lists through the dashboard or have viewers populate them through chat commands. Every destructive action on a List
        (clear, draw, pop, restore) automatically creates a snapshot of its previous contents so you can recover from mistakes. Snapshots that
        you have not explicitly pinned are deleted automatically 30 days after they were created and cannot be recovered after that point.
        Pinned snapshots are retained until you unpin or delete them.
    </p>
    <p>
        Lists you delete are removed immediately, along with all their associated snapshots (including pinned ones). Configuring a List with a
        deadline causes its contents to be snapshotted, cleared, and the List disabled at that moment; the resulting snapshot follows the same
        30-day retention rule.
    </p>

    <h3>Reporting a public overlay</h3>
    <p>
        Every publicly listed overlay carries a "Report" button. Submitting a report stores the reason you wrote, which overlay it was about,
        the date, and the IP address the report was sent from. If you are logged in it also stores your Overlabels account, so we can see who
        filed it. If you are not logged in it stores the email address you entered instead. We do not verify that address; it exists only so we
        can reply to you about the report, and we do not add it to any mailing list.
    </p>
    <p>
        The IP address is stored to detect people filing large numbers of reports, and for nothing else. Reports are visible only to Overlabels
        administrators. They are not shown to the person whose overlay you reported, and we do not tell them who reported it.
    </p>
    <p>
        A report is deleted automatically 180 days after an administrator marks it as handled, which removes the reason, the email address and
        the IP address along with it. Administrators can also delete a report at any time before that. You can ask us to delete a report you
        filed by contacting us at the address in section 12; if you filed it anonymously, write from the address you used so we can find it.
    </p>

    <h3>Duck Designer accounts and owned ducks</h3>
    <p>
        A viewer account that has not logged in or saved a new duck for 90 days is deleted, together with its saved ducks. An account that owns
        a duck is never deleted this way. Deleting a duck, or the whole account, removes its card page for good. Its number is never given to
        anyone else: we keep the number and the date it became owned, and nothing about who owned it.
    </p>
    <p>
        We keep the Bits record of every owned duck for as long as Overlabels offers ducks to own, including after a duck or account is deleted, as
        the record of what the Bits were used for.
    </p>

    <h2>7. Your Rights</h2>
    <p>You have the right to:</p>
    <ul>
        <li>Access your personal information</li>
        <li>Correct inaccurate data</li>
        <li>Request deletion of your data</li>
        <li>Object to processing of your data</li>
        <li>Export your data in a portable format</li>
        <li>Withdraw consent at any time</li>
    </ul>
    <p>
        A viewer account can delete itself: "Delete my account" at the bottom of
        <a href="/ducks">/ducks</a>. You can also delete any saved duck there. For
        a copy of what we hold about you, ask us by email or on Discord (section 12).
    </p>

    <h2>8. Cookies</h2>
    <p>We use cookies only to:</p>
    <ul>
        <li>Keep you logged in</li>
        <li>Remember your preferences</li>
        <li>Improve service performance</li>
    </ul>
    <p>
        You can control cookies through your browser settings, but disabling them may affect service functionality.
    </p>

    <h2>9. Children's Privacy</h2>
    <p>
        Our service is not directed to individuals under 13 years of age. We do not knowingly collect personal information from children under
        13. If you become aware that a child has provided us with personal information, please contact us.
    </p>

    <h2>10. International Data Transfers</h2>
    <p>
        Overlabels is run from the EU and stores your data in the EU. Some of the services listed in section 4 are outside it: Twitch,
        ElevenLabs and Discord are in the United States, Cloudflare's network and event queue run worldwide, and OpenStreetMap is in the United
        Kingdom. For the United States we rely on the EU-US Data Privacy Framework where the company is certified under it, and otherwise on the
        European Commission's Standard Contractual Clauses. The United Kingdom is covered by an adequacy decision of the European Commission.
        The donation services you choose to connect handle your data under their own policies, wherever they are based.
    </p>

    <h2>11. Changes to This Policy</h2>
    <p>
        We may update this Privacy Policy from time to time. We will notify you of any changes by posting the new Privacy Policy on this page
        and updating the "Last updated" date. We encourage you to review this Privacy Policy periodically.
    </p>

    <h2>12. Contact Us</h2>
    <p>If you have questions or concerns about this Privacy Policy, please contact us at:</p>
    <p>
        Email: jasper@emailjasper.com<br />
        Discord: <a href="/discord" target="_blank" rel="noopener noreferrer">overlabels.com/discord</a>
    </p>
@endsection
