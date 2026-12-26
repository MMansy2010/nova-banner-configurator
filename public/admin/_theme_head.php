<?php
/**
 * Shared Admin Theme Head Partial (prevents FOUC + loads admin.css & admin-theme.js)
 */
?>
<script>(function(){try{if(localStorage.getItem('nova_admin_theme')==='dark'){document.documentElement.setAttribute('data-theme','dark');}}catch(e){}})();</script>
<link rel="stylesheet" href="../assets/css/admin.css">
<script src="../assets/js/admin-theme.js" defer></script>
