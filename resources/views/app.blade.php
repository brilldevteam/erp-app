<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', $page['props']['auth']['lang'] ?? substr(app()->getLocale(), 0, 2)) }}" dir="{{ $page['props']['auth']['layout_direction'] ?? 'ltr' }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title inertia>{{ config('app.name', 'WorkDo Dash SaaS') }}</title>

        @php
            // Same brand resolution as resources/js/contexts/brand-context.tsx, so the loader
            // renders in the right colour and mode before the JS bundle has loaded
            $loaderProps = $page['props'] ?? [];
            $loaderRoles = data_get($loaderProps, 'auth.user.roles');
            $loaderBrand = is_array($loaderRoles) && !in_array('superadmin', $loaderRoles)
                ? data_get($loaderProps, 'companyAllSetting', [])
                : data_get($loaderProps, 'adminAllSetting', []);
            $loaderColors = ['blue' => '#3b82f6', 'green' => '#10b981', 'purple' => '#8b5cf6', 'orange' => '#f97316', 'red' => '#ef4444'];
            $loaderThemeColor = data_get($loaderBrand, 'themeColor', 'green');
            $loaderColor = $loaderThemeColor === 'custom'
                ? data_get($loaderBrand, 'customColor', '#10b981')
                : ($loaderColors[$loaderThemeColor] ?? '#10b981');
            if (!is_string($loaderColor) || !preg_match('/^#[0-9a-fA-F]{6}$/', $loaderColor)) {
                $loaderColor = '#10b981';
            }
            $loaderMode = data_get($loaderBrand, 'themeMode', 'light');
            $loaderMode = in_array($loaderMode, ['light', 'dark', 'system'], true) ? $loaderMode : 'light';
        @endphp
        <style>
            #app-loader{--l-accent:{{ $loaderColor }};--l-bg:#fff;--l-text:hsl(240 10% 3.9%);position:fixed;inset:0;z-index:2147483000;display:flex;align-items:center;justify-content:center;font-family:Figtree,ui-sans-serif,system-ui,sans-serif}
            #app-loader::before{content:"";position:absolute;inset:0;background:var(--l-bg);transition:opacity .35s ease}
            #app-loader[data-mode=dark]{--l-bg:hsl(240 10% 3.9%);--l-text:hsl(0 0% 98%)}
            @media (prefers-color-scheme:dark){
                #app-loader[data-mode=system]{--l-bg:hsl(240 10% 3.9%);--l-text:hsl(0 0% 98%)}
            }
            #app-loader .l-body{position:relative;display:flex;flex-direction:column;align-items:center;gap:18px}
            #app-loader .l-squares{display:grid;grid-template-columns:repeat(2,32px);gap:6px;transition:opacity .3s ease}
            #app-loader .l-square{width:32px;height:32px;border-radius:7px;background:color-mix(in srgb,var(--l-accent) 18%,var(--l-bg));animation:l-square-pulse 1.6s ease-in-out infinite}
            #app-loader .l-square:nth-child(2){animation-delay:.2s}
            #app-loader .l-square:nth-child(3){animation-delay:.6s}
            #app-loader .l-square:nth-child(4){animation-delay:.4s}
            #app-loader .l-sr{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap}

            {{-- Progress bar --}}
            #app-loader .l-track{width:min(128px,56vw);height:4px;background:color-mix(in srgb,var(--l-accent) 18%,transparent);border-radius:99px;overflow:hidden;animation:l-fade .3s ease .2s both}
            #app-loader .l-fill{height:100%;background:var(--l-accent);border-radius:99px;transform:scaleX(.04);transform-origin:0 50%;transition:transform .5s cubic-bezier(.22,.9,.3,1)}
            [dir=rtl] #app-loader .l-fill{transform-origin:100% 50%}
            #app-loader.l-complete .l-fill{transition-duration:.22s}

            {{-- Reveal --}}
            #app-loader.l-reveal{-webkit-backdrop-filter:blur(20px) saturate(1.1);backdrop-filter:blur(20px) saturate(1.1)}
            #app-loader.l-reveal::before{opacity:.5}
            #app-loader.l-done{opacity:0;pointer-events:none;-webkit-backdrop-filter:blur(0) saturate(1);backdrop-filter:blur(0) saturate(1);transition:opacity .5s ease .1s,-webkit-backdrop-filter .6s cubic-bezier(.4,0,.2,1),backdrop-filter .6s cubic-bezier(.4,0,.2,1)}
            #app-loader.l-done::before{opacity:0}
            #app-loader.l-done .l-squares{opacity:0}
            @keyframes l-fade{from{opacity:0}to{opacity:1}}
            @keyframes l-square-pulse{0%,70%,100%{opacity:.45;transform:scale(.94)}35%{opacity:1;transform:scale(1);background:color-mix(in srgb,var(--l-accent) 38%,var(--l-bg))}}
            @media (prefers-reduced-motion:reduce){
                #app-loader .l-square,#app-loader .l-track{animation:none!important}
                #app-loader .l-fill{transition:none}
                #app-loader.l-reveal{backdrop-filter:none;-webkit-backdrop-filter:none}
                #app-loader.l-done{transition:opacity .3s ease}
            }
        </style>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />
        <!-- Scripts -->
        <script src="{{ asset('js/jquery.min.js') }}"></script>
        @routes
        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx'])
        @inertiaHead
        <link rel="icon" href="data:,">
    </head>
    <body class="font-sans antialiased">
        {{-- Loader comes before @inertia so it paints before the page data has downloaded --}}
        <div id="app-loader" data-mode="{{ $loaderMode }}" role="status" aria-live="polite">
            <div class="l-body">
                <div class="l-squares" aria-hidden="true">
                    <span class="l-square"></span>
                    <span class="l-square"></span>
                    <span class="l-square"></span>
                    <span class="l-square"></span>
                </div>
                <div class="l-track"><div class="l-fill"></div></div>
                <span class="l-sr">{{ __('Loading...') }}</span>
            </div>
        </div>
        <script>
            // Progress follows real milestones (HTML parsed, bundle run, page mounted) and
            // trickles towards the next one in between, so the bar never looks stuck.
            // Once the page has mounted it shows through blurred while fonts and images
            // settle (capped), then the blur clears.
            (()=>{
                const loader=document.getElementById('app-loader');
                const fill=loader.querySelector('.l-fill');
                const shownAt=performance.now();
                let progress=0,cap=.45,finished=false;
                const set=value=>{
                    progress=Math.min(1,Math.max(progress,value));
                    fill.style.transform='scaleX('+progress+')';
                };
                requestAnimationFrame(()=>set(.12));
                const trickle=setInterval(()=>set(progress+(cap-progress)*.12),200);
                const finish=()=>{
                    if(finished)return;
                    finished=true;
                    clearInterval(trickle);
                    // Cached loads: skip the outro rather than holding the page back
                    if(performance.now()-shownAt<250){loader.remove();return;}
                    set(.85);
                    loader.classList.add('l-reveal');
                    const revealedAt=performance.now();
                    let cleared=false;
                    const clear=()=>{
                        if(cleared)return;
                        cleared=true;
                        loader.classList.add('l-complete');
                        set(1);
                        setTimeout(()=>{
                            loader.classList.add('l-done');
                            setTimeout(()=>loader.remove(),700);
                        },180);
                    };
                    Promise.all([
                        document.fonts&&document.fonts.ready,
                        document.readyState==='complete'||new Promise(resolve=>addEventListener('load',resolve,{once:true})),
                    ]).then(()=>setTimeout(clear,Math.max(0,150-(performance.now()-revealedAt))));
                    setTimeout(clear,400);
                };
                document.addEventListener('DOMContentLoaded',()=>{
                    cap=.92;
                    set(.6);
                    const app=document.getElementById('app');
                    if(!app||app.children.length){finish();return;}
                    const observer=new MutationObserver(()=>{
                        if(app.children.length){observer.disconnect();finish();}
                    });
                    observer.observe(app,{childList:true});
                });
            })();
        </script>
        @inertia
    </body>
</html>
