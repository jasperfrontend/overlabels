@extends('layouts.article', [
    'metaTitle' => 'Terms of Service - Overlabels',
    'metaDescription' => 'Overlabels Terms of Service - Read our terms and conditions for using our stream overlay platform.',
    'canonical' => url('/terms'),
])

@section('content')
    <h1 class="mb-3 text-3xl leading-[1.1] font-bold tracking-tight sm:text-4xl">Terms of Service</h1>
    <p class="text-base text-muted-foreground">Last updated: December 16, 2026 | Effective date: January 13, 2025</p>

    <h2>1. Agreement to Terms</h2>
    <p>
        By accessing or using Overlabels ("Service"), you agree to be bound by these Terms of Service ("Terms"). If you disagree with any part
        of these terms, you do not have permission to access the Service.
    </p>

    <h2>2. Description of Service</h2>
    <p>
        Overlabels provides a platform for creating, managing, and displaying stream overlays for Twitch broadcasters. Our Service includes:
    </p>
    <ul>
        <li>Overlay template creation and customization tools</li>
        <li>Real-time integration with Twitch EventSub</li>
        <li>Browser source URLs for OBS and streaming software</li>
        <li>Analytics and performance tracking</li>
        <li>Template storage and management</li>
    </ul>

    <h2>3. Account Registration</h2>
    <h3>3.1 Account Creation</h3>
    <p>
        To use our Service, you must authenticate through Twitch OAuth. You are responsible for maintaining the security of your Twitch account
        and for all activities that occur under your account.
    </p>

    <h3>3.2 Account Requirements</h3>
    <ul>
        <li>You must be at least 13 years old to use our Service</li>
        <li>You must have a valid Twitch account in good standing</li>
        <li>You must provide accurate and complete information</li>
        <li>You are responsible for all activity under your account</li>
    </ul>

    <h2>4. Acceptable Use Policy</h2>
    <h3>4.1 Permitted Use</h3>
    <p>You may use our Service only for lawful purposes and in accordance with these Terms.</p>

    <h3>4.2 Prohibited Use</h3>
    <p>
        Everything you host on Overlabels ends up on a Twitch stream, so the simplest rule comes first: do not host anything you could not show
        on Twitch under the
        <a href="https://safety.twitch.tv/s/article/Community-Guidelines" target="_blank" rel="noopener noreferrer">Twitch Community Guidelines</a>.
        On top of that, you may not host, show or link to:
    </p>
    <ul>
        <li>Anything that sexualises, exploits or endangers minors. There are no exceptions to this rule.</li>
        <li>Sexual content or nudity</li>
        <li>Hate speech, racism, or content that attacks people for who they are</li>
        <li>Harassment, threats, or content that targets a specific person</li>
        <li>Anything that sells or promotes weapons, drugs or other illegal goods and services</li>
        <li>Gambling, scams, fraud or deceptive offers</li>
        <li>Other people's personal data, such as addresses, phone numbers or private messages</li>
        <li>Content that impersonates a person, a streamer or a brand</li>
        <li>Content you do not have the right to use, such as someone else's artwork, music or fonts</li>
    </ul>
    <p>You also agree not to:</p>
    <ul>
        <li>Break any law that applies to you or to Overlabels</li>
        <li>Upload malicious code, crypto miners, or anything built to harm or track the people who see your overlay</li>
        <li>Use Overlabels for spam, click farming, view or follow botting, or other fake engagement</li>
        <li>Claim to work for, speak for, or be connected to Overlabels, unless we have agreed to it in writing</li>
        <li>Try to get into accounts or systems that are not yours</li>
        <li>Interfere with or disrupt the Service</li>
        <li>Resell access to the hosted Service without our permission</li>
    </ul>
    <p>
        We decide whether content breaks these rules. When it does, we may remove the content or close the account that hosts it.
    </p>

    <h2>5. Intellectual Property Rights</h2>
    <h3>5.1 Our Property</h3>
    <p>
        The Service and its original content, features, and functionality are owned by Overlabels and are protected by international copyright,
        trademark, patent, trade secret, and other intellectual property laws.
    </p>

    <h3>5.2 Your Content</h3>
    <p>
        You retain ownership of any content you create using our Service. By using the Service, you grant us a worldwide, non-exclusive,
        royalty-free license to use, reproduce, and display your content as necessary to provide the Service.
    </p>

    <h3>5.3 Feedback</h3>
    <p>
        Any feedback, suggestions, or ideas you provide about the Service becomes our property and may be used without compensation or
        attribution.
    </p>

    <h2>6. Privacy and Data Protection</h2>
    <p>
        Our Privacy Policy explains what data we collect, why, and who receives it. We process your data because it is needed to provide the
        Service you signed up for, and, for things like security and preventing abuse, because we have a legitimate interest in keeping the
        Service safe and working. Where we need your consent for something, we ask for it separately.
    </p>

    <h2>7. Third-Party Services</h2>
    <p>
        Overlabels works with other services, such as Twitch and the donation services you choose to connect. Every company that receives data,
        what it receives and why, is listed in our
        <a href="/privacy">Privacy Policy</a>.
    </p>
    <p>
        When you use another service through Overlabels, that service's own terms and privacy policy also apply. We are not responsible for how
        other services handle your data.
    </p>

    <h2>8. Disclaimers and Limitations of Liability</h2>
    <h3>8.1 Service Availability</h3>
    <p>
        The Service is provided "as is" and "as available" without warranties of any kind. We do not guarantee uninterrupted, secure, or
        error-free operation of the Service.
    </p>

    <h3>8.2 Limitation of Liability</h3>
    <p>
        To the maximum extent permitted by law, Overlabels shall not be liable for any indirect, incidental, special, consequential, or punitive
        damages, including loss of profits, data, or goodwill.
    </p>

    <h3>8.3 Indemnification</h3>
    <p>
        You agree to indemnify and hold harmless Overlabels from any claims, damages, or expenses arising from your use of the Service or
        violation of these Terms.
    </p>

    <h2>9. Termination</h2>
    <h3>9.1 Termination by You</h3>
    <p>
        You may terminate your account at any time through the account settings or by contacting support.
    </p>

    <h3>9.2 Termination by Us</h3>
    <p>We may suspend or terminate your account immediately for:</p>
    <ul>
        <li>Violation of these Terms</li>
        <li>Fraudulent or illegal activity</li>
        <li>Non-payment of fees</li>
        <li>Harmful behavior toward other users or the Service</li>
    </ul>

    <h3>9.3 Effect of Termination</h3>
    <p>
        Upon termination, your right to use the Service will immediately cease. We may delete your account data after a reasonable period,
        except as required by law.
    </p>

    <h2>10. Dispute Resolution</h2>
    <h3>10.1 Informal Resolution</h3>
    <p>We encourage you to contact us first to resolve any disputes informally.</p>

    <h3>10.2 Governing Law</h3>
    <p>
        These Terms are governed by Dutch law. If you are a consumer living in the EU, you also keep the protection of the mandatory consumer
        laws of the country you live in.
    </p>

    <h2>11. Duck'n Quack ducks and Bits</h2>
    <h3>11.1 Designing and owning</h3>
    <p>
        Designing a duck on <a href="/ducks">overlabels.com/ducks</a> is free.
        Owning it takes 100 Bits, used only in the Duck'n Quack by Overlabels panel on Twitch. Twitch provides and processes Bits under Twitch's own
        terms; we never handle your payment.
    </p>

    <h3>11.2 What owning a duck gives you</h3>
    <p>
        An owned duck is a cosmetic: it gets a number, its design, sheen and border color are fixed for good, it gets a public card with your
        Twitch display name, and it is the duck that swims when you type <code>!duck</code> in a channel that plays Duck'n Quack. It gives no
        advantage in any game. It is a license to use that duck on Overlabels, not property: it cannot be sold, traded or transferred to another
        account, and it has no value outside Overlabels.
    </p>

    <h3>11.3 Numbers</h3>
    <p>
        You pick a number from 1 to a trillion, and we hold it for you for one hour so you can own it. Some numbers are not available to anyone.
        A number is used once, ever: a duck that is deleted or removed keeps its number out of use for good.
    </p>

    <h3>11.4 Where your duck swims</h3>
    <p>
        Your duck appears only in channels whose streamer runs Duck'n Quack, and only while they do. Streamers decide what is on their stream,
        and we do not promise your duck appears in any particular channel.
    </p>

    <h3>11.5 Removal, and no refunds</h3>
    <p>
        An owned duck must follow section 4 like anything else on Overlabels. We may remove a duck, or suspend the account that owns it, for
        breaking these Terms. A duck that is removed, or that you delete yourself, is not refunded, because Bits cannot be refunded by us, and
        its number is not given back.
    </p>

    <h3>11.6 Changes</h3>
    <p>
        We may change how ducks look and behave in the pond, on the card and in Duck'n Quack over time. An owned duck's number, design, sheen and border
        color never change. If we stop running Duck'n Quack or stop offering ducks to own, owned ducks may stop swimming and their cards may go
        offline; that is not refunded either.
    </p>

    <h2>12. Changes to Terms</h2>
    <p>
        We may change these Terms at any time. We will not notify you about changes: the "Last updated" date at the top of this page shows when
        they last changed. Continued use of the Service after a change means you accept the changed Terms.
    </p>

    <h2>13. General Provisions</h2>
    <h3>13.1 Entire Agreement</h3>
    <p>
        These Terms constitute the entire agreement between you and Overlabels regarding the Service.
    </p>

    <h3>13.2 Severability</h3>
    <p>
        If any provision of these Terms is found to be unenforceable, the remaining provisions will continue in effect.
    </p>

    <h3>13.3 Waiver</h3>
    <p>
        Our failure to enforce any right or provision of these Terms will not be considered a waiver.
    </p>

    <h3>13.4 Assignment</h3>
    <p>
        You may not assign or transfer these Terms without our prior written consent. We may assign our rights and obligations without
        restriction.
    </p>

    <h2>14. Contact Information</h2>
    <p>For questions about these Terms of Service, please contact us at:</p>
    <p>
        Email: jasper@emailjasper.com<br />
        Discord: <a href="/discord" target="_blank" rel="noopener noreferrer">overlabels.com/discord</a>
    </p>
@endsection
