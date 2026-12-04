{{--
    What's new: the manifest's changelog, newest first, the latest open and
    older ones collapsed. Native details, no script. Expects $changelog (the
    manifest's list) and optional $class for the section's spacing.
    See docs/private/product-versioning.md, section 7.
--}}
@php
    $kinds = ['new' => 'New', 'changed' => 'Changed', 'fixed' => 'Fixed'];
@endphp
@if (!empty($changelog))
    <section id="whats-new" data-product-row class="scroll-mt-[calc(var(--ol-nav-h)+3rem)] {{ $class ?? 'py-20 sm:py-28' }}">
        <div class="container mx-auto px-4 sm:px-6 lg:px-8">
            <div class="mx-auto max-w-5xl">
                <p class="pp-kicker">What's new</p>
                <h2 class="mb-8 text-3xl font-bold tracking-tight text-balance sm:text-4xl">Version {{ $changelog[0]['version'] }}</h2>
                <div class="pp-faq">
                    @foreach ($changelog as $i => $entry)
                        <details @if ($i === 0) open @endif>
                            <summary>
                                <span>Version {{ $entry['version'] }} <span class="font-normal text-muted-foreground">- {{ \Illuminate\Support\Carbon::parse($entry['date'])->format('F j, Y') }}</span></span>
                            </summary>
                            <p>{{ $entry['summary'] }}</p>
                            @foreach ($kinds as $key => $label)
                                @if (!empty($entry[$key]))
                                    <div class="px-1 pb-5">
                                        <p class="mb-2 text-xs font-semibold tracking-widest text-foreground uppercase">{{ $label }}</p>
                                        <ul class="flex max-w-[40rem] list-disc flex-col gap-1 pl-5 text-muted-foreground">
                                            @foreach ($entry[$key] as $line)
                                                <li>{{ $line }}</li>
                                            @endforeach
                                        </ul>
                                    </div>
                                @endif
                            @endforeach
                        </details>
                    @endforeach
                </div>
            </div>
        </div>
    </section>
@endif
