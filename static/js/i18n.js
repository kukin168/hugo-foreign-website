(function () {
  "use strict";
  var dict={en:{nav_home:"Home",nav_about:"About Us",nav_categories:"Categories",nav_contact:"Contact",footer_terms:"Terms",footer_privacy:"Privacy",footer_shipping:"Shipping",footer_returns:"Returns & Refunds",footer_cookies:"Cookies",footer_payment:"Payment",footer_faq:"FAQ",footer_contact:"Contact Us",footer_rights:"All rights reserved.",all_products:"All Products",back_to_products:"Back to Products",request_quote:"Request a Quote",form_name:"Name",form_email:"Email",form_phone:"WhatsApp / Phone",form_message:"Message"},es:{nav_home:"Inicio",nav_about:"Sobre nosotros",nav_categories:"Categorías",nav_contact:"Contacto",footer_terms:"Términos",footer_privacy:"Privacidad",footer_shipping:"Envíos",footer_returns:"Devoluciones y reembolsos",footer_cookies:"Cookies",footer_payment:"Pagos",footer_faq:"Preguntas frecuentes",footer_contact:"Contáctenos",footer_rights:"Todos los derechos reservados.",all_products:"Todos los productos",back_to_products:"Volver a productos",request_quote:"Solicitar cotización",form_name:"Nombre",form_email:"Correo electrónico",form_phone:"WhatsApp / Teléfono",form_message:"Mensaje"}};
  var key="kukin-lang";
  function applySeo(lang){
    var titleNode=document.querySelector("title[data-seo-title-en][data-seo-title-es]");
    if(titleNode){var title=titleNode.getAttribute(lang==="es"?"data-seo-title-es":"data-seo-title-en");if(title)document.title=title;}
    document.querySelectorAll('meta[data-seo-description-en][data-seo-description-es]').forEach(function(el){
      var value=el.getAttribute(lang==="es"?"data-seo-description-es":"data-seo-description-en");
      if(value)el.setAttribute("content",value);
    });
    document.querySelectorAll('meta[data-seo-title-en][data-seo-title-es]').forEach(function(el){
      var value=el.getAttribute(lang==="es"?"data-seo-title-es":"data-seo-title-en");
      if(value)el.setAttribute("content",value);
    });
  }
  function apply(lang){var d=dict[lang]||dict.en;document.documentElement.lang=lang;applySeo(lang);document.querySelectorAll("[data-i18n-en][data-i18n-es]").forEach(function(el){el.textContent=el.getAttribute(lang==="es"?"data-i18n-es":"data-i18n-en");});document.querySelectorAll("[data-lang-content]").forEach(function(el){el.hidden=el.getAttribute("data-lang-content")!==lang;});document.querySelectorAll("[data-alt-en][data-alt-es]").forEach(function(el){var alt=el.getAttribute(lang==="es"?"data-alt-es":"data-alt-en");if(alt)el.setAttribute("alt",alt);});document.querySelectorAll("[data-i18n]").forEach(function(el){var k=el.getAttribute("data-i18n");if(d[k])el.textContent=d[k];});document.querySelectorAll(".lang-switch button").forEach(function(b){var on=b.getAttribute("data-lang")===lang;b.classList.toggle("active",on);b.setAttribute("aria-pressed",on?"true":"false");});}
  function init(){var lang="en";try{lang=localStorage.getItem(key)==="es"?"es":"en";}catch(e){}apply(lang);document.querySelectorAll(".lang-switch button").forEach(function(b){b.addEventListener("click",function(){var l=b.getAttribute("data-lang");if(!dict[l])return;try{localStorage.setItem(key,l);}catch(e){}apply(l);});});}
  document.addEventListener("submit",function(e){var form=e.target.closest(".pagination-jump");if(!form)return;e.preventDefault();var n=parseInt(form.querySelector("input").value,10);var max=parseInt(form.querySelector("input").max,10);if(n>=1&&n<=max){var base=form.getAttribute("data-base").replace(/page\/\d+\/?$/,'').replace(/\/$/,'');window.location.href=n===1?base+"/":base+"/page/"+n+"/";}});
  if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",init);else init();
})();
