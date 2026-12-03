{{--
    The look of every server-rendered error page, matching the sign-in pages
    (`components/auth/AuthShell`): the app's own ground, the dashboard out of
    focus on one side with the status in front, and the words and buttons in a
    card on the other. Written out here, not taken from the build, so the page
    still renders when the assets are what broke.
--}}
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap">
<style>
    *,*::before,*::after{box-sizing:border-box}
    html,body{margin:0}
    body{min-height:100vh;display:flex;align-items:center;justify-content:center;padding:16px;font-family:Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;color:#111827;-webkit-font-smoothing:antialiased;background-color:#F6F8FC;background-image:radial-gradient(64rem 30rem at 0% 0%,rgb(79 125 243 / .085),transparent 70%),radial-gradient(58rem 28rem at 100% 0%,rgb(139 108 240 / .065),transparent 70%),radial-gradient(70rem 36rem at 50% 108%,rgb(34 179 214 / .045),transparent 70%);background-attachment:fixed}
    .stage{display:grid;gap:16px;width:100%;max-width:560px}
    .brand{display:block;text-align:center;text-decoration:none;border-radius:16px;color:#111827;font-size:40px;font-weight:700;line-height:1;letter-spacing:-.03em}
    .brand.top{padding:12px 0}
    .brand.side{display:none;margin-bottom:32px}

    .art{position:relative;min-width:0;display:flex;align-items:center;justify-content:center;min-height:210px;overflow:hidden;border-radius:28px}
    .art{background:radial-gradient(24rem 24rem at 100% 0%,rgb(255 255 255 / .14),transparent 70%),radial-gradient(26rem 22rem at 25% 108%,rgb(255 255 255 / .12),transparent 70%),linear-gradient(118deg,#4162C9 0%,#7C58CA 46%,#B961BA 76%,#D9846D 100%)}
    /* The welcome card's dot grain along the foot. */
    .art::after{content:'';position:absolute;left:0;right:0;bottom:0;height:224px;opacity:.4;background-image:radial-gradient(circle,rgb(11 11 15 / .22) 1px,transparent 1.4px);background-size:9px 9px;-webkit-mask-image:linear-gradient(to bottom,transparent,#000 85%);mask-image:linear-gradient(to bottom,transparent,#000 85%)}
    .disc{position:relative;z-index:1;display:flex;align-items:center;justify-content:center;width:160px;height:160px;border-radius:50%;background:rgb(255 255 255 / .95);box-shadow:0 0 0 8px rgb(255 255 255 / .3),0 36px 80px -20px rgb(15 23 60 / .55)}
    .code{margin:0;font-size:58px;font-weight:700;line-height:1;letter-spacing:-.06em;color:#2563EB}
    @supports ((-webkit-background-clip:text) or (background-clip:text)){.code{background-image:linear-gradient(135deg,#4162C9,#7C58CA 55%,#B961BA);-webkit-background-clip:text;background-clip:text;color:transparent}}

    main{display:flex;flex-direction:column;min-width:0;padding:24px 20px;border-radius:28px;border:1px solid rgb(226 232 242 / .8);background-color:#fff;background-image:linear-gradient(180deg,rgb(79 125 243 / .06) 0,transparent 96px);box-shadow:0 1px 2px rgb(15 23 42 / .04),0 18px 40px -24px rgb(15 23 42 / .18)}
    .words{width:100%;max-width:400px;margin:auto;padding:8px 0;text-align:center}
    .pill{display:inline-block;margin:0 0 12px;border-radius:999px;padding:4px 12px;background:#F3F6FE;font-size:12px;font-weight:600}
    h1{margin:0;font-weight:300;font-size:32px;line-height:1.15;letter-spacing:-.04em;overflow-wrap:anywhere}
    .detail{margin:8px 0 0;font-size:14px;line-height:1.65;color:#4B5563}
    .actions{display:flex;flex-direction:column;gap:12px;margin-top:24px}
    .btn{position:relative;display:flex;align-items:center;justify-content:center;min-height:52px;padding:0 56px;border-radius:999px;border:1px solid #DDE1EA;background:#fff;color:#111827;font-size:14px;font-weight:600;text-decoration:none}
    .btn:hover{background:#F6F7FA}
    .btn.primary{background:#0B0B0F;border-color:#0B0B0F;color:#fff}
    .btn.primary:hover{background:#1F2937}
    .btn.primary b{position:absolute;right:6px;top:50%;transform:translateY(-50%);display:flex;align-items:center;justify-content:center;width:40px;height:40px;border-radius:50%;background:#fff;color:#0B0B0F}
    .btn.primary svg{width:16px;height:16px}
    .links{margin-top:28px;border-top:1px solid #E7EAF1;padding-top:20px}
    .links p{margin:0;font-size:12.5px;font-weight:500;color:#4B5563}
    .links ul{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin:12px 0 0;padding:0;list-style:none}
    .link{display:flex;flex-direction:column;align-items:center;gap:8px;padding:12px 4px;border:1px solid #E7EAF1;border-radius:18px;background:#fff;font-size:12px;font-weight:600;color:#111827;text-decoration:none}
    .link:hover{border-color:#CBD2E0}
    .link i{display:flex;align-items:center;justify-content:center;width:36px;height:36px;border-radius:12px;color:#fff}
    .btn:focus-visible,.brand:focus-visible,.link:focus-visible{outline:2px solid #111827;outline-offset:2px}
    footer{padding-top:20px;text-align:center;font-size:12px;color:#4B5563}
    footer a{color:#111827;font-weight:600;text-decoration:none}

    @media (min-width:640px){body{padding:24px}h1{font-size:38px}main{padding:24px 40px}}
    @media (min-width:1024px){
        .stage{max-width:1300px;grid-template-columns:1.25fr 1fr}
        .brand.top{display:none}
        .brand.side{display:block;font-size:48px}
        main{min-height:min(660px,calc(100vh - 48px))}
        .art{min-height:520px}
        .art::before{content:'';position:absolute;right:-176px;bottom:-224px;width:520px;height:520px;border-radius:50%;border:1px solid rgb(255 255 255 / .2)}
        .disc{width:290px;height:290px;box-shadow:0 0 0 14px rgb(255 255 255 / .3),0 36px 80px -20px rgb(15 23 60 / .55)}
        .code{font-size:108px}
    }
</style>
