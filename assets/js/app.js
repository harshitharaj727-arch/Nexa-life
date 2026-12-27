$(function () {
  $('.sidebar nav a').removeClass('active').filter(function () {
    return this.pathname === window.location.pathname;
  }).addClass('active');
});
