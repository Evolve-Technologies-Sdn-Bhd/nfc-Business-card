import { ref } from "vue";
import { useToast } from "./useToast";

/**
 * useInvoices — invoice list, statistics and PDF access.
 *
 * Scope follows the page area, not the account flag:
 *   - Admin pages (/AdminManagement/*) → /admin/invoices/*  (all customers)
 *   - Everywhere else                  → /invoices/*        (the signed-in user's own)
 * An admin opening their own portal invoices therefore sees their own invoices
 * instead of hitting the admin API (which also needs billing.invoices).
 *
 * PDFs are fetched with the bearer token and handed out as blobs: an
 * <iframe src> or window.open() cannot send the Authorization header, which
 * is why previews used to fail with 401/404.
 */
export const useInvoices = () => {
  const config = useRuntimeConfig();
  const { $api } = useNuxtApp();
  const route = useRoute();
  const toast = useToast();
  const invoices = ref([]);
  const invoice = ref(null);
  const statistics = ref(null);
  const loading = ref(false);
  const pagination = ref({
    current_page: 1,
    last_page: 1,
    per_page: 15,
    total: 0,
  });

  const isAdminScope = () => String(route?.path || "").startsWith("/AdminManagement");
  const _prefix = () => (isAdminScope() ? "/admin/invoices" : "/invoices");

  /**
   * Fetch invoices list
   */
  const fetchInvoices = async (filters = {}) => {
    loading.value = true;
    try {
      const params = new URLSearchParams();

      if (filters.status) params.append("status", filters.status);
      if (filters.from_date) params.append("from_date", filters.from_date);
      if (filters.to_date) params.append("to_date", filters.to_date);
      if (filters.search) params.append("search", filters.search);
      if (filters.page) params.append("page", filters.page);
      if (filters.per_page) params.append("per_page", filters.per_page);
      if (filters.all_versions) params.append("all_versions", "1");

      const queryString = params.toString();
      const endpoint = `${_prefix()}${queryString ? "?" + queryString : ""}`;

      const response = await $api.get(endpoint);

      if (response.success) {
        invoices.value = response.data.data ?? response.data ?? [];
        if (response.data?.current_page !== undefined) {
          pagination.value = {
            current_page: response.data.current_page,
            last_page: response.data.last_page,
            per_page: response.data.per_page,
            total: response.data.total,
          };
        }
      }

      return response;
    } catch (error) {
      console.error("Error fetching invoices:", error);
      const blocked = error?.response?.data?.blocked_by_guard;
      if (!blocked && toast.error) toast.error("Failed to load invoices");
      throw error;
    } finally {
      loading.value = false;
    }
  };

  /**
   * Fetch single invoice
   */
  const fetchInvoice = async (invoiceId) => {
    loading.value = true;
    try {
      const response = await $api.get(`${_prefix()}/${invoiceId}`);

      if (response.success) {
        invoice.value = response.data;
      }

      return response;
    } catch (error) {
      console.error("Error fetching invoice:", error);
      const blocked = error?.response?.data?.blocked_by_guard;
      if (!blocked && toast.error) toast.error("Failed to load invoice details");
      throw error;
    } finally {
      loading.value = false;
    }
  };

  /**
   * Fetch invoice statistics
   */
  const fetchStatistics = async () => {
    loading.value = true;
    try {
      const response = await $api.get(`${_prefix()}/statistics`);

      if (response.success) {
        statistics.value = response.data;
      }

      return response;
    } catch (error) {
      console.error("Error fetching statistics:", error);
      statistics.value = {
        total_invoices: 0,
        paid_invoices: 0,
        total_amount: 0,
        paid_amount: 0,
        pending_amount: 0,
      };
      const blocked = error?.response?.data?.blocked_by_guard;
      if (!blocked && toast.error) toast.error("Failed to load invoice statistics");
      throw error;
    } finally {
      loading.value = false;
    }
  };

  const getDownloadUrl = (inv) =>
    inv?.id ? `${config.public.apiBaseUrl}${_prefix()}/${inv.id}/download` : null;

  const getPreviewUrl = (inv) =>
    inv?.id ? `${config.public.apiBaseUrl}${_prefix()}/${inv.id}/preview` : null;

  /**
   * Fetch the invoice PDF as a Blob using the bearer token.
   */
  const fetchInvoicePdf = async (inv, { inline = false } = {}) => {
    const url = inline ? getPreviewUrl(inv) : getDownloadUrl(inv);
    if (!url) throw new Error("Invoice not found");

    const token = useCookie("auth-token").value;
    const response = await fetch(url, {
      method: "GET",
      headers: {
        Authorization: `Bearer ${token}`,
        Accept: "application/pdf, application/json",
      },
    });

    const type = response.headers.get("content-type") || "";
    if (!response.ok || !type.includes("pdf")) {
      let message = "The invoice PDF could not be loaded.";
      try {
        const body = await response.json();
        if (body?.message) message = body.message;
      } catch (_) {
        /* not JSON */
      }
      if (response.status === 401) message = "Your session has expired. Please sign in again.";
      if (response.status === 403) message = "You don't have access to this invoice.";
      if (response.status === 404) message = "This invoice no longer exists.";
      const err = new Error(message);
      err.status = response.status;
      throw err;
    }

    return response.blob();
  };

  /**
   * Download invoice PDF.
   */
  const downloadInvoice = async (inv) => {
    try {
      const blob = await fetchInvoicePdf(inv);
      const blobUrl = window.URL.createObjectURL(blob);
      const link = document.createElement("a");
      link.href = blobUrl;
      link.download = `${inv.invoice_number || `invoice-${inv.id}`}.pdf`;
      document.body.appendChild(link);
      link.click();
      document.body.removeChild(link);
      setTimeout(() => window.URL.revokeObjectURL(blobUrl), 1000);

      if (toast.success) toast.success("Invoice downloaded");
    } catch (error) {
      console.error("Error downloading invoice:", error);
      if (toast.error) toast.error(error?.message || "Failed to download invoice");
      throw error;
    }
  };

  /**
   * Format currency
   */
  const formatCurrency = (amount, currency = "MYR") => {
    return new Intl.NumberFormat("en-MY", {
      style: "currency",
      currency: currency,
    }).format(amount);
  };

  /**
   * Format date
   */
  const formatDate = (date) => {
    if (!date) return "-";
    return new Date(date).toLocaleDateString("en-MY", {
      year: "numeric",
      month: "short",
      day: "numeric",
    });
  };

  /**
   * Get status badge class
   */
  const getStatusBadgeClass = (status) => {
    const classes = {
      draft: "bg-gray-100 text-gray-800",
      issued: "bg-blue-100 text-blue-800",
      paid: "bg-green-100 text-green-800",
      cancelled: "bg-red-100 text-red-800",
      refunded: "bg-yellow-100 text-yellow-800",
    };
    return classes[status] || "bg-gray-100 text-gray-800";
  };

  /**
   * Get status label
   */
  const getStatusLabel = (status) => {
    const labels = {
      draft: "Draft",
      issued: "Issued",
      paid: "Paid",
      cancelled: "Cancelled",
      refunded: "Refunded",
    };
    return labels[status] || status;
  };

  return {
    // State
    invoices,
    invoice,
    statistics,
    loading,
    pagination,

    // Methods
    fetchInvoices,
    fetchInvoice,
    fetchStatistics,
    getDownloadUrl,
    getPreviewUrl,
    fetchInvoicePdf,
    downloadInvoice,

    // Utilities
    formatCurrency,
    formatDate,
    getStatusBadgeClass,
    getStatusLabel,
  };
};
