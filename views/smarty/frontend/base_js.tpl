[{if $oViewConf->isAmazonActive()}]
    [{* Queue for the Amazon Pay snippets, see amazonpay-consent.js *}]
    <script src="[{$oViewConf->getAmazonPayConsentScriptUrl()}]"></script>
    [{assign var="amazonPayCmpAttributes" value=$oViewConf->getAmazonPayCmpScriptAttributes()}]
    [{if $amazonPayCmpAttributes}]
        [{* Loader for the consent management platform: runs only when the platform releases it *}]
        <script [{$amazonPayCmpAttributes}]>window.oscAmazonPayLoad();</script>
    [{else}]
        <script src="https://static-eu.payments-amazon.com/checkout.js"></script>
    [{/if}]
[{/if}]
