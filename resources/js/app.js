import './bootstrap';

import $ from 'jquery';
import 'datatables.net-dt';
import 'datatables.net-dt/css/dataTables.dataTables.css';
import select2 from 'select2';
import 'select2/dist/css/select2.css';
import Swal from 'sweetalert2';
import toastr from 'toastr';
import 'toastr/build/toastr.min.css';
import Chart from 'chart.js/auto';

window.$ = window.jQuery = $;
select2($);
window.Swal = Swal;
window.toastr = toastr;
window.Chart = Chart;

toastr.options = {
    closeButton: true,
    progressBar: true,
    positionClass: 'toast-top-right',
    timeOut: 3500,
};

window.dispatchEvent(new Event('app:ready'));
