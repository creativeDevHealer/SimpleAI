import { t } from '@/plugins/i18n'
import { ref, onMounted, onUnmounted } from "vue";
import { fetchApi } from "@/plugins/axios";

export function useCardCom() {
  const lowProfileCode = ref(null);
  const isLoading = ref(false);
  const isReady = ref(false);
  const cardNumberIframe = ref(null);
  const cvvIframe = ref(null);
  const masterIframe = ref(null);

  // CSS for CardCom iframes
  const cardNumberCSS = `
        body {
            margin: 0;
            padding: 0;
            font-family: 'Assistant', sans-serif;
            overflow: hidden;
        }
        input {
            width: 100%;
            padding: 16px 12px;
            border: 1px solid rgba(0, 0, 0, 0.23);
            border-radius: 4px;
            font-size: 16px;
            font-family: 'Assistant', sans-serif;
            transition: border-color 0.3s;
            direction: ltr;
            box-sizing: border-box;
        }
        input:focus {
            outline: none;
            border-color: #4CAF50;
            border-width: 2px;
            padding: 15px 11px;
        }
        input.invalid {
            border-color: #f44336;
        }
        input::placeholder {
            color: rgba(0, 0, 0, 0.38);
        }
        .credit-card {
            display: none !important;
        }
    `;

  const cvvCSS = `
        body {
            margin: 0;
            padding: 0;
            font-family: 'Assistant', sans-serif;
            overflow: hidden;
        }
        input {
            width: 100%;
            padding: 16px 12px;
            border: 1px solid rgba(0, 0, 0, 0.23);
            border-radius: 4px;
            font-size: 16px;
            font-family: 'Assistant', sans-serif;
            transition: border-color 0.3s;
            direction: ltr;
            box-sizing: border-box;
        }
        input:focus {
            outline: none;
            border-color: #4CAF50;
            border-width: 2px;
            padding: 15px 11px;
        }
        input.invalid {
            border-color: #f44336;
        }
        input::placeholder {
            color: rgba(0, 0, 0, 0.38);
        }
    `;

  // Initialize CardCom (create LowProfile deal)
  const initialize = async (
    amount,
    planDetails,
    couponCode = null,
    invoiceName = null,
  ) => {
    try {
      isLoading.value = true;
      const requestData = {
        amount: amount,
        product_name: planDetails.name,
        description: t('payment.subscriptionDescription', { plan: planDetails.name }),
        plan_id: planDetails.id,
      };
      if (couponCode) {
        requestData.coupon_code = couponCode;
      }
      if (invoiceName) {
        requestData.invoice_name = invoiceName;
      }
      const response = await fetchApi("api/payment/cardcom/init", {
        method: "POST",
        data: requestData,
      });

      if (response.status && response.data?.LowProfileId) {
        lowProfileCode.value = response.data.LowProfileId;
        return { success: true };
      }
      const errorMessage = response.message || t('payment.initError');
      return { success: false, message: errorMessage };
    } catch (error) {
      console.error("CardCom initialization error:", error);
      return { success: false, message: t('payment.connectionError') };
    } finally {
      isLoading.value = false;
    }
  };

  // Load CardCom 3DS script
  const load3DSScript = () => {
    return new Promise((resolve) => {
      const existingScript = document.querySelector(
        'script[src*="cardcom.solutions/External/OpenFields/3DS.js"]',
      );
      if (existingScript) {
        resolve();
        return;
      }

      const script = document.createElement("script");
      const time = new Date().getTime();
      script.src = `https://secure.cardcom.solutions/External/OpenFields/3DS.js?v=${time}`;
      script.onload = () => resolve();
      document.head.appendChild(script);
    });
  };

  // Setup iframes with CSS
  const setupIframes = () => {
    if (!masterIframe.value || !lowProfileCode.value) {
      console.error("Master iframe or lowProfileCode not ready");
      return;
    }

    const iframeMessage = {
      action: "init",
      cardFieldCSS: cardNumberCSS,
      cvvFieldCSS: cvvCSS,
      placeholder: "0000-0000-0000-0000",
      cvvPlaceholder: "123",
      lowProfileCode: lowProfileCode.value,
      language: "he",
    };

    masterIframe.value.contentWindow.postMessage(iframeMessage, "*");
    isReady.value = true;
  };

  // Handle messages from CardCom iframes
  const handleFrameMessages = (callback) => {
    const messageHandler = (message) => {
      // Validate message origin
      if (!message.origin.includes("cardcom.solutions")) {
        return;
      }

      const msg = message.data;

      // Log raw message from CardCom
      console.log("🔷 Raw CardCom message:", {
        origin: message.origin,
        action: msg.action,
        data: msg,
      });

      switch (msg.action) {
        case "HandleSubmit":
          console.log("→ HandleSubmit detected");
          callback({ type: "success", data: msg.data });
          break;
        case "HandleError":
        case "HandleEror": // CardCom typo - they send "HandleEror" instead of "HandleError"
          console.log("→ HandleError detected:", msg.message);
          callback({ type: "error", message: msg.message, data: msg });
          break;
        case "handleValidations":
          console.log("→ handleValidations detected:", msg.field, msg.isValid);
          callback({
            type: "validation",
            field: msg.field,
            isValid: msg.isValid,
          });
          break;
        default:
          console.log("→ Unknown action:", msg.action);
          break;
      }
    };

    window.addEventListener("message", messageHandler);

    // Return cleanup function
    return () => {
      window.removeEventListener("message", messageHandler);
    };
  };

  // Update card owner details
  const updateCardOwnerDetails = (name, email, phone) => {
    if (!masterIframe.value) return;

    const data = {
      cardOwnerName: name,
      cardOwnerEmail: email,
      cardOwnerPhone: phone,
    };

    masterIframe.value.contentWindow.postMessage(
      {
        action: "setCardOwnerDetails",
        data,
      },
      "*",
    );
  };

  // Submit payment
  const submitPayment = (paymentData) => {
    if (!masterIframe.value || !isReady.value) {
      console.error("CardCom not ready for payment submission");
      return false;
    }

    const formProps = {
      action: "doTransaction",
      cardOwnerId: paymentData.idNumber || "000000000",
      cardOwnerName: paymentData.cardHolder,
      cardOwnerEmail: paymentData.email || "",
      expirationMonth: paymentData.expiryMonth,
      expirationYear: paymentData.expiryYear,
      cardOwnerPhone: paymentData.phone || "",
      numberOfPayments: "1",
    };

    masterIframe.value.contentWindow.postMessage(formProps, "*");
    return true;
  };

  // Validate fields
  const validateCardNumber = () => {
    if (!masterIframe.value) return;
    masterIframe.value.contentWindow.postMessage(
      { action: "validateCardNumber" },
      "*",
    );
  };

  const validateCvv = () => {
    if (!masterIframe.value) return;
    masterIframe.value.contentWindow.postMessage(
      { action: "validateCvv" },
      "*",
    );
  };

  // Set field validation class
  const setCardNumberClass = (isValid) => {
    if (!masterIframe.value) return;
    const action = isValid
      ? "removeCardNumberFieldClass"
      : "addCardNumberFieldClass";
    masterIframe.value.contentWindow.postMessage(
      {
        action,
        className: "invalid",
      },
      "*",
    );
  };

  const setCvvClass = (isValid) => {
    if (!masterIframe.value) return;
    const action = isValid ? "removeCvvFieldClass" : "addCvvFieldClass";
    masterIframe.value.contentWindow.postMessage(
      {
        action,
        className: "invalid",
      },
      "*",
    );
  };

  return {
    // State
    lowProfileCode,
    isLoading,
    isReady,
    cardNumberIframe,
    cvvIframe,
    masterIframe,

    // Methods
    initialize,
    load3DSScript,
    setupIframes,
    handleFrameMessages,
    updateCardOwnerDetails,
    submitPayment,
    validateCardNumber,
    validateCvv,
    setCardNumberClass,
    setCvvClass,
  };
}
