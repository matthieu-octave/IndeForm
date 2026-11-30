{{--
    Feuilles de styles communes, chacune versionnée par sa date de modification.
    indeform-core.css est chargée par une balise <link> et non plus par @import : une URL @import sans
    version restait en cache (navigateur, Cloudflare) et gardait l’ancien logo après un déploiement.
--}}
<link rel="stylesheet" href="{{ \Mowd\IndeformUi\Suite::asset('indeform-core.css') }}">
<link rel="stylesheet" href="{{ \Mowd\IndeformUi\Suite::asset('indeform.css') }}">
