/* KUKIN site interactions: shared banner carousel and mobile navigation. */
(function () {
  "use strict";

  function initSlider() {
    var slider = document.querySelector(".banner-slider");
    if (!slider) return;

    var slides = Array.prototype.slice.call(slider.querySelectorAll(".slide-item"));
    var dots = Array.prototype.slice.call(slider.querySelectorAll(".slider-dots .dot"));
    var prev = slider.querySelector(".slider-arrow.prev");
    var next = slider.querySelector(".slider-arrow.next");
    if (slides.length < 2) return;

    var current = 0;
    var timer = null;
    var interval = 5000;
    var reducedMotion = window.matchMedia &&
      window.matchMedia("(prefers-reduced-motion: reduce)").matches;

    function showSlide(index) {
      current = (index + slides.length) % slides.length;
      slides.forEach(function (slide, i) {
        var active = i === current;
        slide.classList.toggle("active", active);
        slide.setAttribute("aria-hidden", active ? "false" : "true");
      });
      dots.forEach(function (dot, i) {
        var active = i === current;
        dot.classList.toggle("active", active);
        dot.setAttribute("aria-current", active ? "true" : "false");
      });
    }

    function stopAuto() {
      if (timer) window.clearInterval(timer);
      timer = null;
    }

    function startAuto() {
      stopAuto();
      if (!reducedMotion && !document.hidden) {
        timer = window.setInterval(function () {
          showSlide(current + 1);
        }, interval);
      }
    }

    function goTo(index) {
      showSlide(index);
      startAuto();
    }

    if (next) next.addEventListener("click", function () { goTo(current + 1); });
    if (prev) prev.addEventListener("click", function () { goTo(current - 1); });
    dots.forEach(function (dot, index) {
      dot.addEventListener("click", function () { goTo(index); });
    });

    slider.addEventListener("mouseenter", stopAuto);
    slider.addEventListener("mouseleave", startAuto);
    slider.addEventListener("focusin", stopAuto);
    slider.addEventListener("focusout", startAuto);
    document.addEventListener("visibilitychange", function () {
      if (document.hidden) stopAuto();
      else startAuto();
    });

    showSlide(0);
    startAuto();
  }

  function initMobileNavigation() {
    var toggle = document.getElementById("menu-toggle");
    if (!toggle) return;
    document.querySelectorAll(".nav-list a").forEach(function (link) {
      link.addEventListener("click", function () {
        if (window.matchMedia("(max-width: 760px)").matches) toggle.checked = false;
      });
    });
  }


  function initProductGallery() {
    var gallery = document.querySelector("[data-product-gallery]");
    if (!gallery) return;
    var frame = gallery.querySelector("[data-zoom-container]");
    var mainImage = gallery.querySelector(".product-main-image-element");
    var thumbs = Array.prototype.slice.call(gallery.querySelectorAll(".product-thumbnail"));
    if (!frame || !mainImage) return;

    thumbs.forEach(function (button) {
      button.addEventListener("click", function () {
        var src = button.getAttribute("data-gallery-src");
        if (!src) return;
        mainImage.src = src;
        var alt = document.documentElement.lang === "es"
          ? button.getAttribute("data-alt-es")
          : button.getAttribute("data-alt-en");
        if (alt) mainImage.alt = alt;
        thumbs.forEach(function (item) {
          var active = item === button;
          item.classList.toggle("is-active", active);
          item.setAttribute("aria-pressed", active ? "true" : "false");
        });
        frame.classList.remove("is-zoomed");
        mainImage.style.transformOrigin = "50% 50%";
      });
    });

    frame.addEventListener("pointermove", function (event) {
      if (event.pointerType === "touch") return;
      var rect = frame.getBoundingClientRect();
      var x = Math.max(0, Math.min(100, ((event.clientX - rect.left) / rect.width) * 100));
      var y = Math.max(0, Math.min(100, ((event.clientY - rect.top) / rect.height) * 100));
      mainImage.style.transformOrigin = x + "% " + y + "%";
      frame.classList.add("is-zoomed");
    });
    frame.addEventListener("pointerleave", function () {
      frame.classList.remove("is-zoomed");
      mainImage.style.transformOrigin = "50% 50%";
    });
  }

  document.addEventListener("DOMContentLoaded", function () {
    initSlider();
    initMobileNavigation();
    initProductGallery();
  });
})();
